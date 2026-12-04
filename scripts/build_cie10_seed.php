<?php
/**
 * Build canonical CIE-10 SQL seed from cie-10.csv into docker/mysql/05b_seed_cie10.sql.
 * Filters 3-character clinical categories (^[A-Z][0-9]{2}$) and maps them to
 * clasificaciones_patologia (CRONICA, AGUDA, EPIDEMIOLOGICA).
 */
declare(strict_types=1);

$rootDir = (isset($argv[1]) && is_dir($argv[1])) ? rtrim($argv[1], '/\\') : dirname(__DIR__);
$csvPath = $rootDir . '/cie-10.csv';
$outPath = $rootDir . '/docker/mysql/05b_seed_cie10.sql';

if (!file_exists($csvPath)) {
    fwrite(STDERR, "Error: cie-10.csv not found at {$csvPath}\n");
    exit(1);
}

$handle = fopen($csvPath, 'rb');
if ($handle === false) {
    fwrite(STDERR, "Error: Unable to open {$csvPath}\n");
    exit(1);
}

$header = fgetcsv($handle);
if ($header === false) {
    fwrite(STDERR, "Error: Empty CSV file\n");
    exit(1);
}

$colIndex = array_flip($header);
if (!isset($colIndex['code'], $colIndex['description'])) {
    fwrite(STDERR, "Error: CSV missing required 'code' or 'description' columns\n");
    exit(1);
}

/**
 * Classify a 3-char CIE-10 code into EPIDEMIOLOGICA, CRONICA, or AGUDA.
 *
 * @return array{0: string, 1: int} [sql_var_name, cronica_flag]
 */
function classifyCie10(string $code): array
{
    $letter = $code[0];
    $num = (int) substr($code, 1, 2);

    // EPIDEMIOLOGICA: A00-B99, U00-U99
    if ($letter === 'A' || $letter === 'B' || $letter === 'U') {
        $cronica = ($letter === 'B' && $num >= 20 && $num <= 24) ? 1 : 0;
        return ['@id_epidem', $cronica];
    }

    // CRONICA: C00-D89, E00-E90, F00-F99, G00-G99, H00-H59, I00-I99, J40-J47, K20-K93, L20-L99, M00-M99, N18-N19, Q00-Q99
    $isChronic = match ($letter) {
        'C', 'E', 'F', 'G', 'I', 'M', 'Q' => true,
        'D' => $num <= 89,
        'H' => $num <= 59,
        'J' => $num >= 40 && $num <= 47,
        'K' => $num >= 20 && $num <= 93,
        'L' => $num >= 20 && $num <= 99,
        'N' => $num >= 18 && $num <= 19,
        default => false,
    };

    if ($isChronic) {
        return ['@id_cronica', 1];
    }

    return ['@id_aguda', 0];
}

function sqlEscape(string $value): string
{
    return "'" . str_replace(["\\", "'", "\r", "\n"], ["\\\\", "\\'", '', ' '], $value) . "'";
}

// Seeded patologias (id 1..5 in 05_seeders.sql) preserved intact
$reservedCodes = ['I10' => true, 'E11' => true, 'E10' => true, 'J45' => true, 'E03' => true];
$seenCodes = [];
$seenNames = [
    'hipertension arterial primaria' => true,
    'diabetes mellitus tipo 2' => true,
    'diabetes mellitus tipo 1' => true,
    'asma bronquial cronica' => true,
    'hipotiroidismo primario' => true,
];

$rows = [];
while (($line = fgetcsv($handle)) !== false) {
    $code = strtoupper(trim((string) ($line[$colIndex['code']] ?? '')));
    if (!preg_match('/^[A-Z][0-9]{2}$/', $code)) {
        continue;
    }
    if (isset($reservedCodes[$code]) || isset($seenCodes[$code])) {
        continue;
    }
    $seenCodes[$code] = true;

    $rawDesc = trim((string) ($line[$colIndex['description']] ?? ''));
    if ($rawDesc === '') {
        continue;
    }
    $cleanDesc = str_replace("\xC2\xAD", '', $rawDesc);
    $cleanDesc = preg_replace('/\s+/', ' ', $cleanDesc) ?? $cleanDesc;
    $nombre = mb_substr($cleanDesc, 0, 240, 'UTF-8');

    $normKey = mb_strtolower($nombre, 'UTF-8');
    if (isset($seenNames[$normKey])) {
        $nombre = mb_substr($cleanDesc, 0, 232, 'UTF-8') . " ({$code})";
        $normKey = mb_strtolower($nombre, 'UTF-8');
    }
    $seenNames[$normKey] = true;

    $descripcion = mb_substr("Categoría CIE-10 {$code}: {$cleanDesc}", 0, 255, 'UTF-8');
    [$clasifVar, $cronica] = classifyCie10($code);

    $rows[] = sprintf(
        '(%s, %s, %s, %d, %s, 1)',
        sqlEscape($code),
        sqlEscape($nombre),
        $clasifVar,
        $cronica,
        sqlEscape($descripcion)
    );
}
fclose($handle);

$sql = [];
$sql[] = '-- ============================================================================';
$sql[] = '-- SISTEMA INTEGRADO DE CONTROL DE MEDICAMENTOS (SICM) - AMBULATORIOS MUNICIPALES';
$sql[] = '-- Archivo: docker/mysql/05b_seed_cie10.sql';
$sql[] = '-- Módulo: Catálogo Completo CIE-10 (Categorías Clínicas de 3 Caracteres)';
$sql[] = '-- Generado automáticamente por scripts/build_cie10_seed.php';
$sql[] = '-- ============================================================================';
$sql[] = '';
$sql[] = 'USE control_medicamentos_red;';
$sql[] = '';
$sql[] = "SET @id_cronica = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'CRONICA' LIMIT 1);";
$sql[] = "SET @id_aguda   = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'AGUDA' LIMIT 1);";
$sql[] = "SET @id_epidem  = (SELECT id FROM clasificaciones_patologia WHERE codigo = 'EPIDEMIOLOGICA' LIMIT 1);";
$sql[] = '';

$chunks = array_chunk($rows, 250);
foreach ($chunks as $chunk) {
    $sql[] = 'INSERT INTO patologias (codigo_cie10, nombre, clasificacion_id, cronica, descripcion, activo) VALUES';
    $sql[] = implode(",\n", $chunk);
    $sql[] = 'ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), clasificacion_id = VALUES(clasificacion_id), cronica = VALUES(cronica), descripcion = VALUES(descripcion);';
    $sql[] = '';
}

$content = implode("\n", $sql);
if (file_put_contents($outPath, $content) === false) {
    fwrite(STDERR, "Error: Failed to write {$outPath}\n");
    exit(1);
}

echo 'Generated ' . count($rows) . " CIE-10 patologias into {$outPath}\n";

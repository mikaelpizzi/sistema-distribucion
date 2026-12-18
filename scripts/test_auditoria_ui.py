#!/usr/bin/env python3
import urllib.request
import urllib.parse
import http.cookiejar
import re

BASE_URL = 'http://localhost:8080'
cj = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))

# Login
resp = opener.open(BASE_URL + '/login.php')
html = resp.read().decode('utf-8')
m = re.search(r'name=["\']csrf_token["\']\s+value=["\']([^"\']+)["\']', html)
csrf = m.group(1) if m else ''

data = urllib.parse.urlencode({
    'email': 'admin@salud.prueba.ve',
    'password': 'prueba123',
    'csrf_token': csrf,
    'accion': 'login'
}).encode('utf-8')
req = urllib.request.Request(BASE_URL + '/login.php', data=data, headers={'Content-Type': 'application/x-www-form-urlencoded'})
resp = opener.open(req)

# Test 1: Eventos
resp = opener.open(BASE_URL + '/index.php?tab=auditoria&subtab=eventos')
body = resp.read().decode('utf-8')
assert 'Actividad de Aplicación' in body, 'Falta pestaña Actividad de Aplicación'
assert 'Cambios en Base de Datos' in body, 'Falta pestaña Cambios en Base de Datos'
assert 'Alertas e Incidentes' in body, 'Falta pestaña Alertas e Incidentes'
assert 'FECHA Y HORA' in body.upper(), 'Falta header FECHA Y HORA'
assert 'RESPONSABLE' in body.upper(), 'Falta header RESPONSABLE'
assert 'EVENTO' in body.upper(), 'Falta header EVENTO'
assert 'ENTIDAD AFECTADA' in body.upper(), 'Falta header ENTIDAD AFECTADA'
assert 'ORIGEN' in body.upper(), 'Falta header ORIGEN'
assert 'DETALLE' in body.upper(), 'Falta header DETALLE'
print('[OK] Test 1: Vista eventos verificada con éxito')

# Test 2: Deltas
resp = opener.open(BASE_URL + '/index.php?tab=auditoria&subtab=deltas')
body = resp.read().decode('utf-8')
assert 'ELEMENTO MODIFICADO' in body.upper(), 'Falta header ELEMENTO MODIFICADO'
assert 'CAMBIO REALIZADO' in body.upper(), 'Falta header CAMBIO REALIZADO'
assert 'btn-ver-delta' in body, 'Falta btn-ver-delta'
print('[OK] Test 2: Vista deltas verificada con éxito')

# Test 3: Alertas
resp = opener.open(BASE_URL + '/index.php?tab=auditoria&subtab=alertas')
body = resp.read().decode('utf-8')
assert 'active-danger' in body, 'Falta clase active-danger en pestaña de alertas'
print('[OK] Test 3: Vista alertas verificada con éxito')

# Test 4: Export CSV Eventos
resp = opener.open(BASE_URL + '/procesar.php?accion=exportar_acta_pericial&tab=auditoria&subtab=eventos')
assert resp.status == 200
csv_content = resp.read().decode('utf-8', errors='ignore')
assert 'Fecha y Hora' in csv_content or 'FECHA Y HORA' in csv_content.upper(), 'CSV eventos sin cabecera'
print('[OK] Test 4: Export CSV eventos OK')

# Test 5: Export CSV Deltas
resp = opener.open(BASE_URL + '/procesar.php?accion=exportar_acta_pericial&tab=auditoria&subtab=deltas')
assert resp.status == 200
csv_content = resp.read().decode('utf-8', errors='ignore')
assert 'Campo Modificado' in csv_content or 'CAMPO' in csv_content.upper(), 'CSV deltas sin cabecera'
print('[OK] Test 5: Export CSV deltas OK')

# Test 6: Export CSV Alertas
resp = opener.open(BASE_URL + '/procesar.php?accion=exportar_acta_pericial&tab=auditoria&subtab=alertas')
assert resp.status == 200
disp = resp.headers.get('Content-Disposition', '').lower()
assert 'alertas' in disp, f'Header Content-Disposition no contiene alertas: {disp}'
print('[OK] Test 6: Export CSV alertas OK')

print('============================================================')
print('TODAS LAS PRUEBAS DE AUDITORÍA UI Y EXPORTACIÓN PASARON AL 100%')
print('============================================================')

/**
 * SICM - Sistema Integrado de Control de Medicamentos
 * Global Theme Manager (Light / Dark) with localStorage persistence.
 */
(function (window, document) {
    'use strict';

    var STORAGE_KEY = 'sicm_theme';
    var VALID_THEMES = { light: true, dark: true };

    function getSystemTheme() {
        try {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                return 'dark';
            }
        } catch (e) {
            // Fallback to light if matchMedia is unavailable
        }
        return 'light';
    }

    function getSavedTheme() {
        try {
            var stored = window.localStorage.getItem(STORAGE_KEY);
            if (stored && VALID_THEMES[stored]) {
                return stored;
            }
        } catch (e) {
            // Storage access may be restricted in private browsing contexts
        }
        return null;
    }

    function getTheme() {
        var attr = document.documentElement.getAttribute('data-bs-theme');
        if (attr && VALID_THEMES[attr]) {
            return attr;
        }
        return getSavedTheme() || getSystemTheme();
    }

    function applyTheme(theme) {
        var resolved = VALID_THEMES[theme] ? theme : 'light';
        document.documentElement.setAttribute('data-bs-theme', resolved);
        syncControls(resolved);
        return resolved;
    }

    function setTheme(theme) {
        var resolved = VALID_THEMES[theme] ? theme : 'light';
        try {
            window.localStorage.setItem(STORAGE_KEY, resolved);
        } catch (e) {
            // Ignore storage write errors so UI still updates for the session
        }
        return applyTheme(resolved);
    }

    function toggleTheme() {
        var next = getTheme() === 'dark' ? 'light' : 'dark';
        return setTheme(next);
    }

    function syncControls(activeTheme) {
        var current = VALID_THEMES[activeTheme] ? activeTheme : getTheme();
        var isDark = current === 'dark';

        document.querySelectorAll('[data-theme-toggle]').forEach(function (el) {
            el.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            el.setAttribute('title', isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro');

            var icon = el.querySelector('[data-theme-icon]') || el.querySelector('i.bi');
            if (icon) {
                icon.classList.remove('bi-moon', 'bi-moon-stars', 'bi-sun');
                icon.classList.add(isDark ? 'bi-sun' : 'bi-moon');
            }

            var label = el.querySelector('[data-theme-label]');
            if (label) {
                label.textContent = isDark ? 'Modo claro' : 'Modo oscuro';
            }
        });

        document.querySelectorAll('[data-theme-choice]').forEach(function (el) {
            var choice = el.getAttribute('data-theme-choice');
            var isSelected = choice === current;
            el.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
            el.classList.toggle('active', isSelected);

            if (el.type === 'radio' || el.type === 'checkbox') {
                el.checked = isSelected;
            }
        });
    }

    function bindControls() {
        document.addEventListener('click', function (event) {
            var toggleBtn = event.target.closest('[data-theme-toggle]');
            if (toggleBtn) {
                event.preventDefault();
                toggleTheme();
                return;
            }

            var choiceBtn = event.target.closest('[data-theme-choice]');
            if (choiceBtn) {
                if (choiceBtn.tagName !== 'INPUT') {
                    event.preventDefault();
                }
                var chosen = choiceBtn.getAttribute('data-theme-choice');
                if (VALID_THEMES[chosen]) {
                    setTheme(chosen);
                }
            }
        });

        // Follow OS preference changes only when the user has not saved an explicit choice
        if (window.matchMedia) {
            var mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
            var onMediaChange = function (e) {
                if (!getSavedTheme()) {
                    applyTheme(e.matches ? 'dark' : 'light');
                }
            };
            if (typeof mediaQuery.addEventListener === 'function') {
                mediaQuery.addEventListener('change', onMediaChange);
            } else if (typeof mediaQuery.addListener === 'function') {
                mediaQuery.addListener(onMediaChange);
            }
        }
    }

    window.SICMTheme = {
        getTheme: getTheme,
        setTheme: setTheme,
        toggleTheme: toggleTheme,
        syncControls: syncControls
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            applyTheme(getTheme());
            bindControls();
        });
    } else {
        applyTheme(getTheme());
        bindControls();
    }
})(window, document);

/**
 * RestoBar POS appearance settings.
 * Applies the saved UI style, accent, mode, corners and density, and runs the settings panel.
 * Runs in <head> so the page never flashes the default look. Choices are stored per browser.
 */
(function () {
    'use strict';

    const root = document.documentElement;
    const KEYS = {
        ui: 'restobar_ui',
        accent: 'restobar_accent',
        mode: 'restobar_theme',
        corners: 'restobar_corners',
        density: 'restobar_density'
    };
    const DEFAULTS = { ui: 'plain', accent: 'amber', mode: 'system', corners: 'default', density: 'comfortable' };
    const OPTIONS = {
        ui: ['plain', 'glass', 'soft', 'bold', 'material', 'neon'],
        mode: ['light', 'dark', 'system'],
        corners: ['default', 'sharp', 'round'],
        density: ['comfortable', 'compact']
    };
    // [light mode, dark mode]
    const ACCENTS = {
        amber: ['#d97706', '#f59e0b'],
        blue: ['#2563eb', '#60a5fa'],
        emerald: ['#047857', '#34d399'],
        violet: ['#7c3aed', '#a78bfa'],
        rose: ['#e11d48', '#fb7185'],
        teal: ['#0f766e', '#2dd4bf']
    };
    const DARK_ONLY = ['neon'];
    // Least favourable surfaces any style puts accent text on, per mode
    const TEXT_BACKDROP = { light: '#dbe0e8', dark: '#2f3745' };
    const FILL_BACKDROP = { light: '#ffffff', dark: '#161b22' };
    const INK = '#1c1206';

    const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

    /* ---------- colour maths ---------- */
    const isHex = (value) => /^#[0-9a-f]{6}$/i.test(value || '');
    const toRgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
    const toHex = (rgb) => '#' + rgb.map((c) => Math.round(c).toString(16).padStart(2, '0')).join('');
    const mix = (hex, target, amount) => {
        const a = toRgb(hex);
        const b = toRgb(target);
        return toHex(a.map((c, i) => c + (b[i] - c) * amount));
    };
    const luminance = (hex) => {
        const [r, g, b] = toRgb(hex).map((c) => {
            const v = c / 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    const contrast = (a, b) => {
        const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
        return (hi + 0.05) / (lo + 0.05);
    };
    // Move a colour towards black or white until it is readable on the backdrop
    const ensureContrast = (hex, backdrop, ratio, target) => {
        let result = hex;
        for (let step = 1; step <= 20 && contrast(result, backdrop) < ratio; step++) {
            result = mix(hex, target, step * 0.05);
        }
        return result;
    };

    /* ---------- state ---------- */
    function read(name) {
        let value = null;
        try {
            value = localStorage.getItem(KEYS[name]);
        } catch (err) { /* storage unavailable: use defaults */ }
        if (name === 'accent') {
            return Object.hasOwn(ACCENTS, value || '') || isHex(value) ? value : DEFAULTS.accent;
        }
        return OPTIONS[name].includes(value) ? value : DEFAULTS[name];
    }

    // In-memory copy keeps the panel working when storage is blocked
    const state = {};
    Object.keys(KEYS).forEach((name) => { state[name] = read(name); });

    function store(name, value) {
        try {
            if (value === DEFAULTS[name]) {
                localStorage.removeItem(KEYS[name]);
            } else {
                localStorage.setItem(KEYS[name], value);
            }
            return true;
        } catch (err) {
            return false;
        }
    }

    function resolvedMode() {
        if (DARK_ONLY.includes(state.ui)) {
            return 'dark';
        }
        if (state.mode === 'system') {
            return systemDark.matches ? 'dark' : 'light';
        }
        return state.mode;
    }

    /* ---------- apply ---------- */
    // Plain + Amber is the original look: it uses the values in style.css untouched
    function applyAccent(mode) {
        const original = state.ui === 'plain' && state.accent === 'amber';
        root.classList.toggle('rb-accented', !original);
        root.removeAttribute('style');
        if (original) {
            return;
        }
        const dark = mode === 'dark';
        const base = isHex(state.accent) ? state.accent : ACCENTS[state.accent][dark ? 1 : 0];
        const target = dark ? '#ffffff' : '#000000';
        const fill = ensureContrast(base, FILL_BACKDROP[mode], 3, target);
        const onFill = contrast('#ffffff', fill) >= 4.5 ? '#ffffff' : INK;
        // Hover moves away from the label colour so the label only gets easier to read
        const hover = mix(fill, onFill === INK ? '#ffffff' : '#000000', 0.16);
        // Accent text also sits on badges tinted with the accent itself
        const text = ensureContrast(base, mix(TEXT_BACKDROP[mode], fill, 0.18), 4.6, target);
        const values = {
            '--rb-accent': fill,
            '--rb-accent-hover': hover,
            '--rb-accent-rgb': toRgb(fill).join(', '),
            '--rb-accent-soft': `rgba(${toRgb(fill).join(', ')}, ${dark ? 0.16 : 0.12})`,
            '--rb-on-accent': onFill,
            '--rb-accent-text': text,
            '--rb-accent-text-rgb': toRgb(text).join(', '),
            '--rb-link-hover': text,
            '--bs-link-hover-color-rgb': toRgb(text).join(', '),
            '--rb-tint-rgb': toRgb(fill).join(', '),
            '--rb-tint-soft': `rgba(${toRgb(fill).join(', ')}, 0.12)`,
            '--rb-tint-text': text,
            '--rb-accent-sidebar': ensureContrast(base, '#262f3b', 4.6, '#ffffff')
        };
        Object.entries(values).forEach(([name, value]) => root.style.setProperty(name, value));
    }

    let printing = false;

    function apply() {
        if (printing) {
            return;
        }
        const mode = resolvedMode();
        root.setAttribute('data-ui', state.ui);
        root.classList.toggle('rb-themed', state.ui !== 'plain');
        root.setAttribute('data-bs-theme', mode);
        root.setAttribute('data-corners', state.corners);
        root.setAttribute('data-density', state.density);
        applyAccent(mode);
        syncControls(mode);
    }

    function set(name, value) {
        state[name] = value;
        const saved = store(name, value);
        apply();
        return saved;
    }

    /* ---------- controls ---------- */
    function syncControls(mode) {
        const darkOnly = DARK_ONLY.includes(state.ui);
        const toggle = document.getElementById('themeToggleBtn');
        if (toggle) {
            const isDark = mode === 'dark';
            const label = darkOnly ? 'Neon style is always dark' : (isDark ? 'Switch to light mode' : 'Switch to dark mode');
            toggle.setAttribute('aria-checked', isDark ? 'true' : 'false');
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label);
            toggle.disabled = darkOnly;
        }

        const panel = document.getElementById('appearancePanel');
        if (!panel) {
            return;
        }
        const custom = isHex(state.accent);
        panel.querySelectorAll('input[type="radio"]').forEach((input) => {
            const name = input.name.replace('appearance_', '');
            // With a custom accent no preset is checked
            input.checked = input.value === state[name];
        });
        const picker = panel.querySelector('#appearanceCustomAccent');
        picker.value = custom ? state.accent : ACCENTS[state.accent][mode === 'dark' ? 1 : 0];
        picker.closest('.ap-custom').classList.toggle('is-active', custom);
        panel.querySelector('#appearanceMode').disabled = darkOnly;
        panel.querySelector('#appearanceModeNote').hidden = !darkOnly;
    }

    function bind() {
        const toggle = document.getElementById('themeToggleBtn');
        if (toggle) {
            toggle.addEventListener('click', () => set('mode', resolvedMode() === 'dark' ? 'light' : 'dark'));
        }

        const panel = document.getElementById('appearancePanel');
        if (panel) {
            const status = panel.querySelector('#appearanceStatus');
            const report = (saved) => {
                status.textContent = saved
                    ? 'Saved on this browser.'
                    : 'Applied, but this browser is blocking storage, so it will reset on the next page.';
            };
            const picker = panel.querySelector('#appearanceCustomAccent');

            // Bootstrap leaves focus on the page when a drawer has no backdrop
            panel.addEventListener('shown.bs.offcanvas', () => {
                panel.querySelector('input[name="appearance_ui"]:checked').focus({ focusVisible: false });
            });
            panel.addEventListener('change', (event) => {
                const input = event.target;
                if (input.type !== 'radio') {
                    return;
                }
                const name = input.name.replace('appearance_', '');
                report(set(name, input.value));
            });
            picker.addEventListener('input', () => report(set('accent', picker.value)));
            panel.querySelector('#appearanceReset').addEventListener('click', () => {
                const saved = Object.keys(DEFAULTS).map((name) => {
                    state[name] = DEFAULTS[name];
                    return store(name, DEFAULTS[name]);
                }).every(Boolean);
                apply();
                status.textContent = saved ? 'Back to the default look.' : 'Reset for this page only: storage is blocked.';
            });
        }
        syncControls(resolvedMode());
    }

    try {
        if (localStorage.getItem('restobar_sidebar_collapsed') === '1') {
            root.classList.add('sidebar-collapsed');
        }
    } catch (err) { /* ignore */ }

    apply();
    systemDark.addEventListener('change', apply);
    // Keep other open tabs of the POS in step
    window.addEventListener('storage', (event) => {
        if (event.key === null || Object.values(KEYS).includes(event.key)) {
            Object.keys(KEYS).forEach((name) => { state[name] = read(name); });
            apply();
        }
    });
    // Paper always gets the plain light look. Browsers also report a colour-scheme change
    // while printing, so apply() is held off until printing ends.
    window.addEventListener('beforeprint', () => {
        printing = true;
        root.removeAttribute('style');
        root.classList.remove('rb-accented', 'rb-themed');
        root.setAttribute('data-bs-theme', 'light');
    });
    window.addEventListener('afterprint', () => {
        printing = false;
        apply();
    });
    document.addEventListener('DOMContentLoaded', bind);

    window.RestoBarAppearance = { get: () => Object.assign({}, state), set: set };
})();

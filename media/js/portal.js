/**
 * com_zabbix portal: shared helpers (window.ZabbixPortal) and filters that apply as soon as an
 * option is chosen.
 *
 * @license GNU General Public License version 2 or later
 */
(() => {
  'use strict';

  const t = (key, fallback) => {
    const text = window.Joomla && Joomla.Text ? Joomla.Text._(key, '') : '';

    return text || fallback || key;
  };

  /** Create an element: el('td', {class: 'x', text: 'y', style: {color: 'red'}}, [children]). */
  const el = (tag, attrs = {}, children = []) => {
    const node = document.createElement(tag);

    Object.entries(attrs).forEach(([name, value]) => {
      if (value === null || value === undefined || value === false) {
        return;
      }

      if (name === 'text') {
        node.textContent = value;
      } else if (name === 'style') {
        // As properties, not as a style attribute: allowed by a strict Content Security Policy.
        Object.entries(value).forEach(([property, v]) => node.style.setProperty(property, String(v)));
      } else if (name === 'class') {
        node.className = value;
      } else {
        node.setAttribute(name, value === true ? '' : value);
      }
    });

    (Array.isArray(children) ? children : [children]).forEach((child) => {
      if (child !== null && child !== undefined && child !== false) {
        node.append(child instanceof Node ? child : document.createTextNode(String(child)));
      }
    });

    return node;
  };

  const pad = (n) => String(n).padStart(2, '0');
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  /** Date parts of a Unix time in a time zone. */
  const parts = (unix, zone) => {
    const out = {};

    try {
      new Intl.DateTimeFormat('en-GB', {
        timeZone: zone || undefined,
        year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric', hourCycle: 'h23',
      }).formatToParts(new Date(unix * 1000)).forEach((p) => { out[p.type] = p.value; });
    } catch (e) {
      const d = new Date(unix * 1000);
      Object.assign(out, { year: d.getFullYear(), month: d.getMonth() + 1, day: d.getDate(), hour: d.getHours(), minute: d.getMinutes(), second: d.getSeconds() });
    }

    return { Y: +out.year, m: +out.month, d: +out.day, H: +out.hour % 24, i: +out.minute, s: +out.second };
  };

  /** Format with a PHP-style pattern: d m Y M H h i s A. */
  const format = (unix, pattern, zone) => {
    const p = parts(unix, zone);

    return pattern.replace(/[dmYMHhisA]/g, (c) => ({
      d: pad(p.d), m: pad(p.m), Y: p.Y, M: MONTHS[p.m - 1], H: pad(p.H), h: pad(((p.H + 11) % 12) + 1), i: pad(p.i), s: pad(p.s), A: p.H < 12 ? 'AM' : 'PM',
    }[c]));
  };

  const makeFormatter = (cfg = {}) => {
    const time = cfg.hour12 ? (cfg.secs ? 'h:i:s A' : 'h:i A') : (cfg.secs ? 'H:i:s' : 'H:i');
    const date = cfg.date || 'd/m/Y';

    return {
      dateTime: (unix) => (unix > 0 ? format(unix, `${date} ${time}`, cfg.zone) : '—'),
      time: (unix) => format(unix, time, cfg.zone),
      short: (unix, span) => (span > 172800 ? format(unix, date.replace(/^Y[\/.\- ]|[\/.\- ]?Y/, ''), cfg.zone) : format(unix, cfg.hour12 ? 'h:i A' : 'H:i', cfg.zone)),
    };
  };

  /** The 3 largest units, as Zabbix's convertUnitsS(): "1h 38m 51s", "21d 3h 42m". */
  const duration = (seconds) => {
    let s = Math.floor(Math.max(0, seconds));
    const out = [];
    let first = null;

    [['y', 31536000], ['M', 2592000], ['d', 86400], ['h', 3600], ['m', 60], ['s', 1]].some(([unit, len], level) => {
      const count = Math.floor(s / len);

      if (count > 0) {
        out.push(`${count}${unit}`);
        s -= count * len;
        first = first === null ? level : first;
      }

      return first !== null && level - first >= 2;
    });

    return out.length ? out.join(' ') : '0';
  };

  /** "64 days, 01:54:51", as Zabbix's convertUnitsUptime(). */
  const uptime = (seconds) => {
    const s = Math.max(0, Math.round(seconds));
    const days = Math.floor(s / 86400);
    const rest = s - days * 86400;
    const pad = (n) => String(n).padStart(2, '0');
    const time = `${pad(Math.floor(rest / 3600))}:${pad(Math.floor((rest % 3600) / 60))}:${pad(rest % 60)}`;

    return days ? `${days} ${days === 1 ? 'day' : 'days'}, ${time}` : time;
  };

  /**
   * Number with units as Zabbix shows it (convertUnits()): units after a space, K/M/G (1024 for
   * B and Bps), no prefix for %, ms, rpm and units starting with "!" (not shown).
   */
  const number = (value, units = '') => {
    if (value === null || value === undefined || Number.isNaN(value)) {
      return '';
    }

    if (units === 's') {
      return duration(value);
    }

    if (units === 'uptime') {
      return uptime(value);
    }

    let unit = units || '';
    const noPrefix = ['%', 'ms', 'rpm', 'RPM'];

    if (unit.startsWith('!')) {
      unit = unit.slice(1);
      noPrefix.push(unit);
    }

    if (unit === '' || noPrefix.includes(unit) || Math.abs(value) < 1) {
      return unit ? `${trim(value)} ${unit}` : trim(value);
    }

    const base = unit === 'B' || unit === 'Bps' ? 1024 : 1000;
    const prefixes = ['', 'K', 'M', 'G', 'T', 'P'];
    let v = value;
    let i = 0;

    while (Math.abs(v) >= base && i < prefixes.length - 1) {
      v /= base;
      i += 1;
    }

    return `${trim(v)} ${prefixes[i]}${unit}`;
  };

  const trim = (v) => {
    const digits = Math.abs(v) >= 100 ? 0 : (Math.abs(v) >= 10 ? 1 : 2);

    return String(Number(v.toFixed(digits)));
  };

  const severityName = (s) => t(`COM_ZABBIX_SEVERITY_${s}`, ['Not classified', 'Information', 'Warning', 'Average', 'High', 'Disaster'][s]);

  // Severity colours as set in Zabbix (Administration → General → Trigger displaying options),
  // sent by the page; Zabbix's defaults otherwise.
  const SEVERITY_COLOURS = (() => {
    const defaults = ['#97AAB3', '#7499FF', '#FFC859', '#FFA059', '#E97659', '#E45959'];
    const options = window.Joomla && Joomla.getOptions ? Joomla.getOptions('com_zabbix.colours', {}) : {};
    const sent = Array.isArray(options.severity) ? options.severity : [];

    return defaults.map((d, i) => (/^#[0-9a-f]{6}$/i.test(sent[i] || '') ? sent[i] : d));
  })();
  const severityColour = (s) => SEVERITY_COLOURS[Math.max(0, Math.min(5, Number(s) || 0))];

  // The page's severity badges, cards and boxes use these colours (CSS variables, set as
  // properties: allowed by a strict Content Security Policy).
  document.querySelectorAll('[data-zbx-root]').forEach((root) => {
    SEVERITY_COLOURS.forEach((colour, i) => root.style.setProperty(`--zbx-sev-${i}`, colour));
  });

  /** Ends a fetch that hangs (30 s by default): an AbortSignal, also in browsers without AbortSignal.timeout(). */
  const timeoutSignal = (ms = 30000) => {
    if (typeof AbortSignal !== 'undefined' && typeof AbortSignal.timeout === 'function') {
      return AbortSignal.timeout(ms);
    }

    const controller = new AbortController();
    setTimeout(() => controller.abort(), ms);

    return controller.signal;
  };

  /*
   * Light or dark, as the page around the portal (portal.css, "dark mode"):
   * 1. data-bs-theme / data-color-scheme "dark" or "light" on the nearest parent that has it;
   * 2. else the colour the template paints behind the portal;
   * 3. else (nothing painted) the browser's canvas: dark only if the page asks for a dark colour
   *    scheme and the system is dark.
   * Kept up to date when the template switches (attribute or class changes, system setting).
   * Not when Integration Settings → System → Dark mode fixes the mode (data-zbx-mode="fixed").
   */
  const rgb = (colour) => {
    const m = /rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:\s*[,/]\s*([\d.]+)(%?))?\s*\)/.exec(colour || '');

    if (!m) {
      return null;
    }

    const alpha = m[4] === undefined ? 1 : Number(m[4]) / (m[5] ? 100 : 1);

    return { r: Number(m[1]), g: Number(m[2]), b: Number(m[3]), alpha };
  };

  // WCAG relative luminance.
  const luminance = ({ r, g, b }) => [r, g, b]
    .map((v) => { const c = v / 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; })
    .reduce((sum, c, i) => sum + c * [0.2126, 0.7152, 0.0722][i], 0);

  const systemDark = () => Boolean(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);

  const pageTheme = (root) => {
    for (let node = root.parentElement; node; node = node.parentElement) {
      const mode = node.getAttribute('data-bs-theme') || node.getAttribute('data-color-scheme');

      if (mode === 'dark' || mode === 'light') {
        return mode;
      }
    }

    for (let node = root.parentElement; node; node = node.parentElement) {
      const colour = rgb(getComputedStyle(node).backgroundColor);

      if (colour && colour.alpha >= 0.5) {
        // Dark when white text would read better on it than black text.
        return luminance(colour) < 0.179 ? 'dark' : 'light';
      }
    }

    const scheme = getComputedStyle(document.documentElement).colorScheme || '';

    return scheme.includes('dark') && (!scheme.includes('light') || systemDark()) ? 'dark' : 'light';
  };

  const applyTheme = () => {
    // A mode fixed in Integration Settings (data-zbx-mode="fixed") is left as the page has it.
    document.querySelectorAll('[data-zbx-root]:not([data-zbx-mode="fixed"])').forEach((root) => {
      const theme = pageTheme(root);

      if (root.getAttribute('data-zbx-theme') !== theme) {
        root.setAttribute('data-zbx-theme', theme);
      }
    });
  };

  // A change of the page: look now, and once more half a second later (when a colour transition
  // of the template has ended). Changes in between are covered by that second look, so a page
  // that animates styles all the time costs two looks per half second, not one per frame.
  let themeTimer = 0;
  const queueTheme = () => {
    if (themeTimer) {
      return;
    }

    requestAnimationFrame(applyTheme);
    themeTimer = setTimeout(() => {
      themeTimer = 0;
      applyTheme();
    }, 500);
  };

  applyTheme();

  if (typeof MutationObserver !== 'undefined') {
    // Parents of the portal only: its own widgets change classes all the time.
    const observer = new MutationObserver((records) => {
      if (records.some((r) => !(r.target.closest && r.target.closest('[data-zbx-root]')))) {
        queueTheme();
      }
    });
    observer.observe(document.documentElement, { attributes: true, subtree: true, attributeFilter: ['data-bs-theme', 'data-color-scheme', 'class', 'style'] });
  }

  window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', queueTheme);

  window.ZabbixPortal = { t, el, format, parts, makeFormatter, duration, number, severityName, severityColour, timeoutSignal };

  // Filters that apply as soon as an option is chosen.
  document.addEventListener('change', (event) => {
    const field = event.target.closest('[data-zbx-autosubmit]');

    if (field && field.form) {
      field.form.requestSubmit ? field.form.requestSubmit() : field.form.submit();
    }
  });
})();


class RetroGauge
{
    #cx = 120;
    #cy = 118;
    #needle = null;
    #lcd = null;
    #lcdValue = null;
    #cfg;
    #current = -180;

    constructor(host, cfg)
    {
        this.#cfg = Object.assign({min: 0, unit: '', minorPerMajor: 2, caption: ''}, cfg);

        const title = document.createElement('div');
        title.className = 'analogue_gauge__title';
        title.textContent = this.#cfg.title;

        host.replaceChildren(title);
        host.insertAdjacentHTML('beforeend', this.#buildSvg());
        host.insertAdjacentHTML(
            'beforeend',
            `<div class="analogue_gauge__lcd" aria-live="polite"><span class="analogue_gauge__lcd-value">-</span>`
            + (this.#cfg.unit ? `<span class="analogue_gauge__lcd-unit">${this.#cfg.unit}</span>` : '')
            + `</div>`
        );

        this.#needle = host.querySelector('.rg-needle');
        this.#lcd = host.querySelector('.analogue_gauge__lcd');
        this.#lcdValue = host.querySelector('.analogue_gauge__lcd-value');
    }

    static #polar(cx, cy, r, deg)
    {
        const a = deg * Math.PI / 180;
        return [cx + r * Math.cos(a), cy - r * Math.sin(a)];
    }

    static #arc(cx, cy, r, d0, d1)
    {
        const s = RetroGauge.#polar(cx, cy, r, d0), e = RetroGauge.#polar(cx, cy, r, d1);
        const lg = Math.abs(d0 - d1) > 180 ? 1 : 0;
        return `M${s[0].toFixed(2)} ${s[1].toFixed(2)} A${r} ${r} 0 ${lg} 1 ${e[0].toFixed(2)} ${e[1].toFixed(2)}`;
    }

    static #degFor(f)
    {
        return 180 - 180 * f;
    }

    static #easeOut(x)
    {
        return 1 - Math.pow(1 - x, 3);
    }

    #buildSvg()
    {
        const c = this.#cfg, cx = this.#cx, cy = this.#cy;
        const zR = 92, zW = 12, tOut = 84, tMajI = 74, tMinI = 79, lblR = 58, nLen = 84, nTail = 12;

        // faint full track, then the coloured zones over it
        let zones = `<path d="${RetroGauge.#arc(cx, cy, zR, 180, 0)}" fill="none" style="stroke: currentColor; opacity: 0.12" stroke-width="${zW}"/>`;
        c.zones.forEach(z => {
            zones += `<path d="${RetroGauge.#arc(cx, cy, zR, RetroGauge.#degFor(z[0]), RetroGauge.#degFor(z[1]))}" fill="none" style="stroke: ${z[2]}" stroke-width="${zW}"/>`;
        });

        let ticks = '', labels = '';
        const steps = c.majorCount * c.minorPerMajor;
        for (let k = 0; k <= steps; k++)
        {
            const f = k / steps, deg = RetroGauge.#degFor(f), maj = (k % c.minorPerMajor === 0);
            const o = RetroGauge.#polar(cx, cy, tOut, deg), i = RetroGauge.#polar(cx, cy, maj ? tMajI : tMinI, deg);
            ticks += `<line x1="${o[0].toFixed(2)}" y1="${o[1].toFixed(2)}" x2="${i[0].toFixed(2)}" y2="${i[1].toFixed(2)}" stroke="currentColor" stroke-width="${maj ? 2.4 : 1.2}" opacity="${maj ? 0.9 : 0.5}"/>`;
            if (maj)
            {
                const val = c.min + f * (c.max - c.min), l = RetroGauge.#polar(cx, cy, lblR, deg);
                labels += `<text x="${l[0].toFixed(2)}" y="${(l[1] + 4).toFixed(2)}" font-size="11" fill="currentColor" opacity="0.75" text-anchor="middle">${c.tickLabel(val)}</text>`;
            }
        }

        const needle = `<g class="rg-needle" transform="rotate(-180 ${cx} ${cy})"><polygon points="${cx + nLen},${cy} ${cx},${cy - 4} ${cx - nTail},${cy} ${cx},${cy + 4}" fill="currentColor"/></g>`;
        const hub = `<circle cx="${cx}" cy="${cy}" r="7" fill="currentColor"/><circle cx="${cx}" cy="${cy}" r="2.5" style="fill: var(--background-color)"/>`;
        const caption = c.caption
            ? `<text x="${cx}" y="${cy - 26}" font-size="11" fill="currentColor" opacity="0.6" text-anchor="middle">${c.caption}</text>`
            : '';

        return `<svg viewBox="0 0 240 132" aria-hidden="true" style="font-family: inherit">`
            + zones + ticks + labels + caption
            + needle + hub + `</svg>`;
    }

    setValue(v)
    {
        const c = this.#cfg;
        const f = Math.max(0, Math.min(1, (v - c.min) / (c.max - c.min)));
        const target = 180 * f - 180;
        this.#lcd.classList.toggle('is-over', v > c.max);
        this.#lcdValue.textContent = c.lcd(v);

        const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduceMotion)
        {
            this.#needle.setAttribute('transform', `rotate(${target.toFixed(2)} ${this.#cx} ${this.#cy})`);
            this.#current = target;
            return;
        }

        const from = this.#current, t0 = performance.now(), dur = 700;
        const tick = now => {
            const p = Math.min(1, (now - t0) / dur);
            const d = from + (target - from) * RetroGauge.#easeOut(p);
            this.#needle.setAttribute('transform', `rotate(${d.toFixed(2)} ${this.#cx} ${this.#cy})`);
            if (p < 1) requestAnimationFrame(tick); else this.#current = target;
        };
        requestAnimationFrame(tick);
    }
}

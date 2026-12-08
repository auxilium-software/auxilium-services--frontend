(function() {
    'use strict';

    const chartInstances = {};

    /**
     * Resolve a CSS colour expression (e.g. "var(--brand-color)") to [r, g, b, a].
     */
    function resolveColour(expression, fallback = [0, 0, 0, 1])
    {
        const probe = document.createElement('span');
        probe.style.display = 'none';
        probe.style.color = expression;
        (document.body || document.documentElement).appendChild(probe);
        const computed = getComputedStyle(probe).color;
        probe.remove();

        let match = computed.match(/rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)(?:[,\s/]+([\d.]+))?\s*\)/);
        if (match)
        {
            return [+match[1], +match[2], +match[3], match[4] === undefined ? 1 : +match[4]];
        }

        // color-mix() and friends come back as color(srgb r g b [/ a]) with 0-1 channels
        match = computed.match(/color\(srgb\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)(?:\s*\/\s*([\d.]+))?\s*\)/);
        if (match)
        {
            return [+match[1] * 255, +match[2] * 255, +match[3] * 255, match[4] === undefined ? 1 : +match[4]];
        }

        return fallback;
    }

    function rgba(channels, alpha = channels[3])
    {
        const [r, g, b] = channels.map(c => Math.round(c));
        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    /**
     * Mix two resolved colours, `amount` (0-1) of the first.
     */
    function mix(first, second, amount)
    {
        return [0, 1, 2].map(i => first[i] * amount + second[i] * (1 - amount)).concat(1);
    }

    function token(name)
    {
        return resolveColour(`var(${name})`);
    }

    const foreground = token('--foreground-color');
    const background = token('--background-color');
    const brand = token('--brand-color');

    // dark brand colours disappear on a dark background, so in dark mode lines use the brand mixed toward the text colour
    const luminance = c => (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255;
    const brandLine = luminance(background) > 0.5 ? brand : mix(brand, foreground, 0.4);

    const AdminChartColours = {
        // primary colours
        primary: rgba(brandLine),
        primaryLight: rgba(mix(brandLine, background, 0.7)),
        primaryLighter: rgba(mix(brandLine, background, 0.45)),
        highlight: rgba(token('--brand-color-ui-highlight')),

        // status colours (the portal's badge colours)
        success: rgba(token('--positive-badge-color')),
        successLight: rgba(token('--positive-badge-color'), 0.6),
        warning: rgba(token('--neutral-badge-color')),
        warningLight: rgba(token('--neutral-badge-color'), 0.6),
        danger: rgba(token('--negative-badge-color')),
        dangerLight: rgba(token('--negative-badge-color'), 0.6),
        info: rgba(token('--information-color')),
        infoLight: rgba(token('--information-color'), 0.6),

        // neutral colours
        gray: rgba(mix(foreground, background, 0.5)),
        grayLight: rgba(mix(foreground, background, 0.22)),
        grayLighter: rgba(mix(foreground, background, 0.09)),
        text: rgba(foreground),
        textMuted: rgba(mix(foreground, background, 0.72)),
        background: rgba(background),

        // chart-specific colours
        gridLines: rgba(mix(foreground, background, 0.12)),
        gridLinesDark: rgba(foreground),

        // dataset colours (for multi-series charts)
        datasets: [],
        datasetsAlpha: [],
    };

    [
        brandLine,
        token('--information-color'),
        token('--positive-badge-color'),
        token('--neutral-badge-color'),
        token('--negative-badge-color'),
        token('--brand-color-ui-highlight'),
        mix(foreground, background, 0.55),
        mix(token('--information-color'), foreground, 0.5),
    ].forEach(colour => {
        AdminChartColours.datasets.push(rgba(colour, 1));
        AdminChartColours.datasetsAlpha.push(rgba(colour, 0.2));
    });

    const FONT_FAMILY = '"Atkinson Hyperlegible", "Helvetica", "Arial", sans-serif';

    // chart text follows the page size, so large fonts mode makes the axes larger too
    const rootFontSize = parseFloat(getComputedStyle(document.documentElement).fontSize) || 19;
    const FONT_SIZE = Math.round(rootFontSize * 0.68);
    const FONT_SIZE_SMALL = Math.round(rootFontSize * 0.62);

    const axisTicks = {
        font: { family: FONT_FAMILY, size: FONT_SIZE_SMALL },
        color: AdminChartColours.textMuted,
        maxRotation: 0,
        autoSkip: true,
        autoSkipPadding: 16,
    };

    const axisBorder = {
        color: AdminChartColours.gridLinesDark,
        width: 2,
    };

    const AdminChartDefaults = {
        // shared defaults for all chart types
        global: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
                legend: {
                    display: true,
                    position: 'bottom',
                    labels: {
                        font: { family: FONT_FAMILY, size: FONT_SIZE },
                        color: AdminChartColours.text,
                        boxWidth: 12,
                        boxHeight: 12,
                        padding: 14,
                        usePointStyle: false,
                    },
                },

                // drawn like the portal's brand-alternate panels
                tooltip: {
                    enabled: true,
                    backgroundColor: rgba(token('--brand-color-alternate')),
                    titleColor: rgba(token('--brand-color-alternate-contrast')),
                    bodyColor: rgba(token('--brand-color-alternate-contrast')),
                    borderColor: AdminChartColours.gridLinesDark,
                    borderWidth: 0,
                    titleFont: { family: FONT_FAMILY, size: FONT_SIZE, weight: 'bold' },
                    bodyFont: { family: FONT_FAMILY, size: FONT_SIZE },
                    padding: 10,
                    cornerRadius: 0,
                    displayColors: true,
                    boxWidth: 10,
                    boxHeight: 10,
                    boxPadding: 4,
                },

                title: {
                    display: false, // we're using `.chart-container__header` instead
                    font: { family: FONT_FAMILY, size: FONT_SIZE, weight: 'bold' },
                    color: AdminChartColours.text,
                },
            },

            animation: {
                duration: 400,
                easing: 'easeOutQuart',
            },
        },

        // line chart specifics
        line: {
            tension: 0.25,
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 5,
            pointBackgroundColor: AdminChartColours.background,
            pointBorderWidth: 2,
            fill: true,

            scales: {
                x: {
                    grid: { color: AdminChartColours.gridLines, lineWidth: 1, drawTicks: true, tickLength: 4 },
                    ticks: axisTicks,
                    border: axisBorder,
                },
                y: {
                    grid: { color: AdminChartColours.gridLines, lineWidth: 1 },
                    ticks: axisTicks,
                    border: axisBorder,
                    beginAtZero: true,
                },
            },
        },

        // bar chart specifics
        bar: {
            borderWidth: 0,
            borderRadius: 0,

            scales: {
                x: {
                    grid: { display: false },
                    ticks: axisTicks,
                    border: axisBorder,
                },
                y: {
                    grid: { color: AdminChartColours.gridLines, lineWidth: 1 },
                    ticks: axisTicks,
                    border: axisBorder,
                    beginAtZero: true,
                },
            },
        },

        // pie/doughnut chart specifics
        pie: {
            borderWidth: 2,
            borderColor: AdminChartColours.background,
            hoverOffset: 6,
        },

        doughnut: {
            borderWidth: 2,
            borderColor: AdminChartColours.background,
            hoverOffset: 6,
            cutout: '55%',
        },

        // radar chart specifics
        radar: {
            borderWidth: 2,
            pointRadius: 3,
            pointBackgroundColor: AdminChartColours.background,
            pointBorderWidth: 2,

            scales: {
                r: {
                    grid: { color: AdminChartColours.gridLines },
                    angleLines: { color: AdminChartColours.gridLines },
                    pointLabels: axisTicks,
                    ticks: { ...axisTicks, backdropColor: 'transparent' },
                },
            },
        },

        // polar area chart specifics
        polarArea: {
            borderWidth: 2,
            borderColor: AdminChartColours.background,
        },
    };

    /**
     * Get a colour from the palette.
     * @param {number} index - Index of the colour.
     * @param {boolean} withAlpha - Return the translucent fill version.
     * @return {string} The colour as an rgba() string.
     */
    function getColour(index, withAlpha = false)
    {
        const colours = withAlpha
            ? AdminChartColours.datasetsAlpha
            : AdminChartColours.datasets;
        return colours[index % colours.length];
    }

    /**
     * Resolve any CSS colour (including "var(--token)") to an rgba() string the canvas understands.
     * @param {string} expression - CSS colour expression.
     * @param {number|undefined} alpha - Optional alpha override.
     */
    function cssColour(expression, alpha)
    {
        const channels = resolveColour(expression);
        return rgba(channels, alpha ?? channels[3]);
    }

    /**
     * Generate gradient for area/line fills.
     * @param {CanvasRenderingContext2D} ctx - Canvas context.
     * @param {string} colour - Base colour, as rgb() or rgba().
     */
    function createGradient(ctx, colour)
    {
        const channels = (colour.match(/[\d.]+/g) || [0, 0, 0]).slice(0, 3).map(Number);
        const gradient = ctx.createLinearGradient(0, 0, 0, ctx.canvas.height);
        gradient.addColorStop(0, rgba(channels, 0.35));
        gradient.addColorStop(1, rgba(channels, 0));
        return gradient;
    }

    /**
     * Merge user options with admin defaults.
     * @param {string} chartType - Type of chart (line, bar, pie, etc...).
     * @param {object} userOptions - User-provided options.
     */
    function mergeOptions(chartType, userOptions = {})
    {
        const defaults = {
            ...AdminChartDefaults.global,
            ...AdminChartDefaults[chartType],
        };

        return deepMerge(defaults, userOptions);
    }

    /**
     * Deep merge utility
     */
    function deepMerge(target, source)
    {
        const result = { ...target };

        for (const key in source)
        {
            if (source[key] instanceof Object && !Array.isArray(source[key]) && typeof source[key] !== 'function' && key in target)
            {
                result[key] = deepMerge(target[key], source[key]);
            }
            else
            {
                result[key] = source[key];
            }
        }

        return result;
    }

    function destroyChart(canvas)
    {
        const id = typeof canvas === 'string' ? canvas : canvas.id;
        if (id && chartInstances[id]) {
            chartInstances[id].destroy();
            delete chartInstances[id];
        }
    }

    function createChart(canvas, type, data, options = {})
    {
        destroyChart(canvas);

        const ctx = typeof canvas === 'string'
            ? document.getElementById(canvas).getContext('2d')
            : canvas.getContext('2d');

        // auto-apply colours if not specified
        if (data.datasets)
        {
            data.datasets.forEach((dataset, i) => {
                if (!dataset.backgroundColor) {
                    if (type === 'line' || type === 'radar')
                    {
                        dataset.backgroundColor = getColour(i, true);
                        dataset.borderColor = getColour(i);
                        dataset.pointBorderColor = getColour(i);
                    }
                    else if (type === 'bar')
                    {
                        dataset.backgroundColor = getColour(i);
                        dataset.borderColor = getColour(i);
                    }
                    else if (type === 'pie' || type === 'doughnut' || type === 'polarArea')
                    {
                        dataset.backgroundColor = AdminChartColours.datasets;
                        dataset.borderColor = AdminChartColours.background;
                    }
                }
            });
        }

        const mergedOptions = mergeOptions(type, options);

        const chart = new Chart(ctx, {
            type: type,
            data: data,
            options: mergedOptions,
        });

        // track the instance
        const id = typeof canvas === 'string' ? canvas : canvas.id;
        if (id) chartInstances[id] = chart;

        return chart;
    }

    // ============================================
    // shorthand chart creators
    // ============================================
    function createLineChart(canvas, labels, datasets, options = {})
    {
        return createChart(canvas, 'line', { labels, datasets }, options);
    }

    function createBarChart(canvas, labels, datasets, options = {})
    {
        return createChart(canvas, 'bar', { labels, datasets }, options);
    }

    function createPieChart(canvas, labels, data, options = {})
    {
        return createChart(canvas, 'pie', {
            labels,
            datasets: [{ data }],
        }, options);
    }

    function createDoughnutChart(canvas, labels, data, options = {})
    {
        return createChart(canvas, 'doughnut', {
            labels,
            datasets: [{ data }],
        }, options);
    }

    function createRadarChart(canvas, labels, datasets, options = {})
    {
        return createChart(canvas, 'radar', { labels, datasets }, options);
    }

    // ============================================
    // apply global Chart.js defaults
    // ============================================
    if (typeof Chart !== 'undefined')
    {
        Chart.defaults.font.family = FONT_FAMILY;
        Chart.defaults.font.size = FONT_SIZE;
        Chart.defaults.color = AdminChartColours.text;
        Chart.defaults.borderColor = AdminChartColours.gridLines;
    }

    // ============================================
    // export to global scope
    // ============================================
    window.AdminChart = {
        colors: AdminChartColours,
        defaults: AdminChartDefaults,

        // core functions
        create: createChart,
        getColor: getColour,
        cssColour: cssColour,
        createGradient: createGradient,
        mergeOptions: mergeOptions,

        // shorthand creators
        line: createLineChart,
        bar: createBarChart,
        pie: createPieChart,
        doughnut: createDoughnutChart,
        radar: createRadarChart,
    };

})();

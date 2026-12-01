class Localisation
{
    static async translate(text, substitutions = {})
    {
        const cacheKey = JSON.stringify({ text, substitutions });
        if (Localisation._cache && cacheKey in Localisation._cache)
        {
            return Localisation._cache[cacheKey];
        }

        try
        {
            const response = await fetch('/API/Translate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ text, substitutions }),
            });

            if (!response.ok)
            {
                console.error('Translation request failed:', response.status);
                return Localisation.substitute(text, substitutions);
            }

            const data = await response.json();
            if (data.success)
            {
                if (!Localisation._cache) Localisation._cache = {};
                Localisation._cache[cacheKey] = data.translated;
                return data.translated;
            }

            console.error('Translation error:', data.error);
            return Localisation.substitute(text, substitutions);
        }
        catch (error)
        {
            console.error('Translation fetch error:', error);
            return Localisation.substitute(text, substitutions);
        }
    }

    static substitute(text, substitutions = {})
    {
        let result = text;
        for (const key in substitutions)
        {
            result = result.split(key).join(String(substitutions[key]));
        }
        return result;
    }

    static translateSync(text)
    {
        if (Localisation._cache && Localisation._cache[text]) {
            return Localisation._cache[text];
        }

        return text;
    }

    static async preloadTranslations(texts)
    {
        if (!Localisation._cache) {
            Localisation._cache = {};
        }

        const promises = texts.map(text =>
            Localisation.translate(text).then(translated => {
                Localisation._cache[text] = translated;
            })
        );

        await Promise.all(promises);
    }

    // ==================================================

    static get locale()
    {
        return document.documentElement.lang || undefined;
    }

    static #toDate(value)
    {
        if (value === null || value === undefined || value === '')
        {
            return null;
        }

        const date = value instanceof Date ? value : new Date(value);
        return isNaN(date.getTime()) ? null : date;
    }

    static formatDate(value, options = { day: 'numeric', month: 'short', year: 'numeric' })
    {
        const date = Localisation.#toDate(value);
        if (date === null)
        {
            return null;
        }

        try
        {
            return new Intl.DateTimeFormat(Localisation.locale, options).format(date);
        }
        catch
        {
            return date.toLocaleDateString(undefined, options);
        }
    }

    static formatRelativeTime(value)
    {
        const date = Localisation.#toDate(value);
        if (date === null)
        {
            return null;
        }

        let formatter;
        try
        {
            formatter = new Intl.RelativeTimeFormat(Localisation.locale, { numeric: 'auto' });
        }
        catch
        {
            formatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
        }

        const seconds = (date.getTime() - Date.now()) / 1000;
        const units = [
            ['year',   31536000],
            ['month',  2592000],
            ['week',   604800],
            ['day',    86400],
            ['hour',   3600],
            ['minute', 60],
        ];

        for (const [unit, size] of units)
        {
            if (Math.abs(seconds) >= size)
            {
                return formatter.format(Math.round(seconds / size), unit);
            }
        }

        return formatter.format(Math.round(seconds), 'second');
    }

    static languageName(code)
    {
        if (!code)
        {
            return null;
        }

        try
        {
            const language = String(code).split(/[-_]/)[0];
            return new Intl.DisplayNames([Localisation.locale], { type: 'language' }).of(language) ?? code;
        }
        catch
        {
            return code;
        }
    }
}

class EmailView
{
    static #previewCharacters = 500;
    static #previewLines = 8;

    static async load(fileBaseUrl)
    {
        try
        {
            const response = await fetch(`${fileBaseUrl}/email`, { credentials: 'same-origin' });
            if (!response.ok)
            {
                return null;
            }
            return await response.json();
        }
        catch (error)
        {
            console.error('Failed to load email:', error);
            return null;
        }
    }

    static async render(container, email, { fileBaseUrl, showFileLink = true, truncate = true })
    {
        container.replaceChildren();
        container.classList.add('message-item', 'message-email');
        container.classList.remove('message-loading');

        const header = EmailView.#element('div', 'message-header');
        const subject = EmailView.#element('span', 'message-subject');
        subject.textContent = email.subject || await Localisation.translate('(no subject)');
        header.appendChild(subject);

        const badges = EmailView.#element('span', 'message-badges');
        const badge = EmailView.#element('span', 'message-badge message-badge-email');
        badge.textContent = await Localisation.translate('Email');
        badges.appendChild(badge);
        header.appendChild(badges);
        container.appendChild(header);

        const byline = EmailView.#element('div', 'message-byline');
        const from = EmailView.#element('span', 'message-email-from');
        from.textContent = EmailView.formatAddresses(email.from);
        byline.appendChild(from);

        if (email.date)
        {
            const date = new Date(email.date);
            const time = EmailView.#element('time', 'message-date');
            time.dateTime = date.toISOString();
            time.textContent = date.toLocaleString(document.documentElement.lang || 'en-GB', {
                day: 'numeric',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
            byline.appendChild(time);
            container.dataset.sortDate = date.toISOString();
        }
        container.appendChild(byline);

        const recipients = EmailView.#element('div', 'message-email-recipients');
        if (email.to?.length)
        {
            recipients.appendChild(await EmailView.#labelledLine('To', EmailView.formatAddresses(email.to)));
        }
        if (email.cc?.length)
        {
            recipients.appendChild(await EmailView.#labelledLine('Cc', EmailView.formatAddresses(email.cc)));
        }
        if (recipients.childElementCount > 0)
        {
            container.appendChild(recipients);
        }

        container.appendChild(await EmailView.#body(email.text || '', truncate));

        if (email.attachments?.length)
        {
            container.appendChild(await EmailView.#attachments(email.attachments, fileBaseUrl));
        }

        const actions = EmailView.#element('div', 'message-meta');
        if (showFileLink)
        {
            const view = EmailView.#element('a', 'navigational-link');
            view.href = fileBaseUrl;
            view.textContent = await Localisation.translate('Open email');
            actions.appendChild(view);
        }
        const download = EmailView.#element('a', 'navigational-link');
        download.href = `${fileBaseUrl}/download`;
        download.textContent = await Localisation.translate('Download .eml');
        actions.appendChild(download);
        container.appendChild(actions);
    }

    static async renderFailure(container, fileBaseUrl, filename = null)
    {
        container.replaceChildren();
        container.classList.remove('message-loading');
        container.classList.add('message-item', 'message-failed');

        const header = EmailView.#element('div', 'message-header');
        const subject = EmailView.#element('span', 'message-subject');
        subject.textContent = filename || await Localisation.translate('Email');
        header.appendChild(subject);
        container.appendChild(header);

        const note = EmailView.#element('div', 'message-content');
        note.textContent = await Localisation.translate('This email could not be read. You can still download the original file.');
        container.appendChild(note);

        const actions = EmailView.#element('div', 'message-meta');
        const download = EmailView.#element('a', 'navigational-link');
        download.href = `${fileBaseUrl}/download`;
        download.textContent = await Localisation.translate('Download .eml');
        actions.appendChild(download);
        container.appendChild(actions);
    }

    static formatAddresses(addresses)
    {
        return (addresses || [])
            .map(address => address.name ? `${address.name} <${address.address}>` : address.address)
            .join(', ');
    }

    static async #labelledLine(label, value)
    {
        const line = EmailView.#element('div');
        const strong = EmailView.#element('strong');
        strong.textContent = `${await Localisation.translate(label)}: `;
        line.appendChild(strong);
        line.appendChild(document.createTextNode(value));
        return line;
    }

    static async #body(text, truncate)
    {
        const body = EmailView.#element('div', 'message-content');

        let previewLength = Math.min(text.length, EmailView.#previewCharacters);
        let lineBreaksSeen = 0;
        for (let i = 0; i < previewLength; i++)
        {
            if (text[i] === '\n' && ++lineBreaksSeen >= EmailView.#previewLines)
            {
                previewLength = i;
                break;
            }
        }

        const full = EmailView.#element('span');
        full.textContent = text;

        if (!truncate || previewLength >= text.trimEnd().length)
        {
            body.appendChild(full);
            return body;
        }

        const preview = EmailView.#element('span');
        preview.textContent = text.slice(0, previewLength).trimEnd() + '…';

        const expand = EmailView.#element('a', 'inline-icon more-icon');
        expand.href = '#';
        expand.title = await Localisation.translate('Show full text');

        const collapse = EmailView.#element('a', 'inline-icon close-fullscreen-icon');
        collapse.href = '#';
        collapse.title = await Localisation.translate('Hide full text');

        full.hidden = true;
        collapse.hidden = true;

        const toggle = (showFull) => (event) => {
            event.preventDefault();
            full.hidden = !showFull;
            collapse.hidden = !showFull;
            preview.hidden = showFull;
            expand.hidden = showFull;
        };
        expand.addEventListener('click', toggle(true));
        collapse.addEventListener('click', toggle(false));

        body.append(preview, expand, full, collapse);
        return body;
    }

    static async #attachments(attachments, fileBaseUrl)
    {
        const wrapper = EmailView.#element('div', 'message-email-attachments');
        const heading = EmailView.#element('strong');
        heading.textContent = await Localisation.translate('Attachments');
        wrapper.appendChild(heading);

        const list = EmailView.#element('ul', 'collection-list');
        for (const attachment of attachments)
        {
            const item = EmailView.#element('li');
            const link = EmailView.#element('a', 'navigational-link');
            link.href = `${fileBaseUrl}/email/attachments/${encodeURIComponent(attachment.index)}`;

            const icon = EmailView.#element('span', 'inline-icon-shift-left inline-icon-low-margin file-present-icon');
            icon.setAttribute('aria-hidden', 'true');
            link.appendChild(icon);
            link.appendChild(document.createTextNode(attachment.filename));
            item.appendChild(link);

            if (attachment.size !== null && attachment.size !== undefined)
            {
                const size = EmailView.#element('small');
                size.textContent = ` (${EmailView.formatSize(attachment.size)})`;
                item.appendChild(size);
            }

            list.appendChild(item);
        }
        wrapper.appendChild(list);
        return wrapper;
    }

    static formatSize(bytes)
    {
        const units = ['B', 'KB', 'MB', 'GB'];
        let size = Number(bytes);
        let unit = 0;
        while (size >= 1024 && unit < units.length - 1)
        {
            size /= 1024;
            unit++;
        }
        return `${unit === 0 ? size : size.toFixed(1)} ${units[unit]}`;
    }

    static #element(tag, className = null)
    {
        const element = document.createElement(tag);
        if (className)
        {
            element.className = className;
        }
        return element;
    }
}

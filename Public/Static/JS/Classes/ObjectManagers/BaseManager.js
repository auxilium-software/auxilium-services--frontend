class BaseManager {
    constructor()
    {
        this.apiClient = new APIInteractions();
        this.modalElement = null;
    }

    closeModal()
    {
        if (this.modalElement)
        {
            this.modalElement.remove();
            this.modalElement = null;
        }
    }

    showError(message)
    {
        new ToastNotification(message, 'alert-circle', 'error');
    }

    showSuccess(message)
    {
        new ToastNotification(message, 'check-circle', 'success');
    }

    formatDateTimeLocal(date)
    {
        const d = new Date(date);
        const offset = d.getTimezoneOffset() * 60000;
        return new Date(d - offset).toISOString().slice(0, 16);
    }

    getInitials(name)
    {
        if (!name) return '??';
        return name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2);
    }

    async makeRequest(method, endpoint, data = null, totpCode = null)
    {
        try {
            let status, response;

            switch(method) {
                case 'GET':
                    [status, response] = await this.apiClient.API_GET(endpoint, totpCode);
                    break;
                case 'POST':
                    [status, response] = await this.apiClient.API_POST(endpoint, data, totpCode);
                    break;
                case 'PATCH':
                    [status, response] = await this.apiClient.API_PATCH(endpoint, data, totpCode);
                    break;
                case 'DELETE':
                    [status, response] = await this.apiClient.API_DELETE(endpoint, totpCode);
                    break;
                default:
                    throw new Error(`Unsupported method: ${method}`);
            }

            if (status === null || status >= 400)
            {
                const reason = response?.detail
                    || response?.message
                    || (typeof response === 'string' ? response : null)
                    || 'Request failed';

                const requestError = new Error(reason);
                requestError.status = status;
                throw requestError;
            }

            return response;
        } catch (error) {
            console.error(`API ${method} request failed:`, error);
            throw error;
        }
    }

    /**
     * Escapes text for use in HTML, including inside attribute values.
     * Use this for anything that comes from the API before putting it into innerHTML.
     */
    escapeHtml(value)
    {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
}

class UserManager extends BaseManager {
    static CORE_DETAIL_FIELDS = [
        { key: 'telephoneNumber', label: 'Telephone Number', type: 'tel',  autocomplete: 'tel' },
        { key: 'dateOfBirth',     label: 'Date of Birth',    type: 'date', autocomplete: 'bday' },
        { key: 'addressLine1',    label: 'Address Line 1',   type: 'text', autocomplete: 'address-line1' },
        { key: 'addressLine2',    label: 'Address Line 2',   type: 'text', autocomplete: 'address-line2' },
        { key: 'town',            label: 'Town',             type: 'text', autocomplete: 'address-level2' },
        { key: 'county',          label: 'County',           type: 'text', autocomplete: 'address-level1' },
        { key: 'postcode',        label: 'Postcode',         type: 'text', autocomplete: 'postal-code' },
        { key: 'country',         label: 'Country',          type: 'text', autocomplete: 'country-name' },
    ];

    static REDACTED = '[REDACTED]';

    constructor(userId, isSelf = false) {
        super();
        this.userId = userId;
        this.isSelf = isSelf;
        this.basePath = `/api/v3/users/${userId}`;
        this.updatePath = isSelf ? '/api/v3/me' : this.basePath;
    }

    async modifyCoreDetails()
    {
        let userData;
        try
        {
            userData = await this.makeRequest('GET', this.basePath);
        }
        catch (error)
        {
            this.showError(await Localisation.translate('Failed to load user details'));
            return;
        }

        const original = { fullName: userData.fullName || '' };
        for (const field of UserManager.CORE_DETAIL_FIELDS)
        {
            const value = userData[field.key];
            original[field.key] = (value && value !== UserManager.REDACTED) ? String(value) : '';
        }

        const inputStyle = 'width: 100%; padding: 0.75em; border: 1px solid #ddd; border-radius: 4px; font-family: inherit;';

        const fieldInputs = [];
        for (const field of UserManager.CORE_DETAIL_FIELDS)
        {
            fieldInputs.push(`
                <div>
                    <label for="user-detail-${field.key}">${await Localisation.translate(field.label)}</label>
                    <input type="${field.type}" id="user-detail-${field.key}" autocomplete="${field.autocomplete}" maxlength="255" style="${inputStyle}">
                </div>
            `);
        }

        const totpInput = this.isSelf ? '' : `
            <div>
                <label for="user-detail-totp">
                    ${await Localisation.translate('Authenticator Code')} <span class="asterisk-hidden-text">(${await Localisation.translate('required')})</span>
                </label>
                <input type="text" id="user-detail-totp" required maxlength="6" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" style="${inputStyle}">
            </div>
        `;

        const overlay = document.createElement('div');
        overlay.className = 'ToDoCreatorModal-Overlay';

        const modal = document.createElement('div');
        modal.className = 'ToDoCreatorModal';

        modal.innerHTML = `
            <div class="ToDoCreatorModal-Header">
                <h2>${await Localisation.translate('Edit Personal Details')}</h2>
                <p style="font-size: 0.9em; color: #666; margin-top: 0.5em;">
                    ${await Localisation.translate('Leave a field blank to clear it.')}
                </p>
            </div>

            <form id="modify-user-details-form" class="ToDoCreatorModal-Body">
                <div>
                    <label for="user-detail-fullName">
                        ${await Localisation.translate('Full Name')} <span class="asterisk-hidden-text">(${await Localisation.translate('required')})</span>
                    </label>
                    <input type="text" id="user-detail-fullName" required maxlength="255" autocomplete="name" style="${inputStyle}">
                </div>

                ${fieldInputs.join('')}

                ${totpInput}

                <div class="todo-modal-buttons">
                    <button type="button" id="cancel-btn" class="button todo-cancel-btn">
                        ${await Localisation.translate('Cancel')}
                    </button>
                    <button type="submit" id="save-btn" class="button todo-save-btn">
                        ${await Localisation.translate('Save Changes')}
                    </button>
                </div>
            </form>
        `;

        overlay.appendChild(modal);
        document.body.appendChild(overlay);
        this.modalElement = overlay;

        const inputs = { fullName: document.getElementById('user-detail-fullName') };
        for (const field of UserManager.CORE_DETAIL_FIELDS)
        {
            inputs[field.key] = document.getElementById(`user-detail-${field.key}`);
        }
        for (const key in inputs)
        {
            inputs[key].value = original[key];
        }

        const dateOfBirthInput = inputs['dateOfBirth'];
        dateOfBirthInput.max = new Date().toISOString().slice(0, 10);
        dateOfBirthInput.min = '1900-01-01';

        document.getElementById('cancel-btn').onclick = () => this.closeModal();
        overlay.onclick = (e) => {
            if (e.target === overlay) this.closeModal();
        };

        document.getElementById('modify-user-details-form').onsubmit = async (e) => {
            e.preventDefault();

            if (!inputs.fullName.value.trim())
            {
                this.showError(await Localisation.translate('Please enter a full name'));
                return;
            }

            const changes = {};
            for (const key in inputs)
            {
                const value = inputs[key].value.trim();
                if (value !== original[key]) changes[key] = value;
            }

            if (Object.keys(changes).length === 0)
            {
                this.closeModal();
                return;
            }

            const submitBtn = document.getElementById('save-btn');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = await Localisation.translate('Saving...');

            try
            {
                const totpCode = this.isSelf ? null : document.getElementById('user-detail-totp').value.trim();
                const [status, response] = await this.apiClient.API_PATCH(this.updatePath, changes, totpCode);

                if (status === null || status >= 400)
                {
                    throw new Error(response?.detail || response?.message || response || 'Request failed');
                }

                this.showSuccess(await Localisation.translate('Personal details updated successfully.'));
                this.closeModal();

                if (this.onSuccess) {
                    this.onSuccess();
                } else {
                    setTimeout(() => window.location.reload(), 500);
                }
            }
            catch (error)
            {
                this.showError(await Localisation.translate('Failed to update personal details: {error_message}', {
                    '{error_message}': error.message,
                }));

                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            }
        };

        inputs.fullName.focus();
    }
}

class SetInitialPasswordFormHandler
{
    static RULES = {
        MinimumLength:           (password, minimum) => password.length >= minimum,
        RequireUppercase:        (password) => /\p{Lu}/u.test(password),
        RequireLowercase:        (password) => /\p{Ll}/u.test(password),
        RequireNumeric:          (password) => /\p{Nd}/u.test(password),
        RequireSpecialCharacter: (password) => /[^\p{L}\p{Nd}]/u.test(password),
    };

    static ICON_CLASSES = {
        pending: null,
        met:     'check-icon',
        unmet:   'close-icon',
    };

    static TEXT = {
        Met:       "(done)",
        NotMet:    "(not yet)",
        AllMet:    "Your password meets all the requirements.",
        NotAllMet: "Your password doesn't meet all the requirements yet.",
    };

    constructor()
    {
        this.form = document.getElementById('SetPasswordForm');
        this.submitButton = document.getElementById('SetPasswordButton');
        this.newPasswordField = document.getElementById('new_password');
        this.confirmPasswordField = document.getElementById('confirm_password');
        this.tokenErrorMessage = document.getElementById('TokenErrorMessage');

        this.requirementsPanel = document.getElementById('PasswordRequirements');
        this.requirementsSummary = document.getElementById('PasswordRequirementsSummary');
        this.matchPanel = document.getElementById('PasswordMatchRequirement');

        this.activeRules = {};
        this.lastAllMet = null;

        const params = new URLSearchParams(window.location.search);
        this.token = params.get('token');

        this.initializeForm();
    }

    initializeForm()
    {
        if (!this.token)
        {
            this.form.style.display = 'none';
            this.tokenErrorMessage.style.display = 'block';
            return;
        }

        this.form.addEventListener('submit', (e) => this.handleSubmit(e));

        this.newPasswordField.addEventListener('input', () => {
            this.clearFieldError('NewPassword');
            this.updateRequirements();
            this.updateMatch();
        });

        this.confirmPasswordField.addEventListener('input', () => {
            this.clearFieldError('ConfirmPassword');
            this.updateMatch();
        });

        this.newPasswordField.focus();
        this.loadPolicy();
    }

    static text(name)
    {
        return Localisation.translateSync(SetInitialPasswordFormHandler.TEXT[name]);
    }


    async loadPolicy()
    {
        let settings;
        try
        {
            [settings] = await Promise.all([
                SystemSettingsUtilities.getVisibleSystemSettings(),
                Localisation.preloadTranslations(Object.values(SetInitialPasswordFormHandler.TEXT)),
            ]);
        }
        catch (error)
        {
            console.warn('Could not load the password policy, so the requirements list is hidden:', error);
            return;
        }

        for (const ruleName of Object.keys(SetInitialPasswordFormHandler.RULES))
        {
            const value = settings[`Policies.Password.${ruleName}`];

            if (ruleName === 'MinimumLength')
            {
                const minimum = parseInt(value, 10);
                if (minimum > 0) this.activeRules[ruleName] = minimum;
            }
            else if (value === true || value === 'true')
            {
                this.activeRules[ruleName] = true;
            }
        }

        if (Object.keys(this.activeRules).length === 0)
        {
            return;
        }

        for (const item of this.requirementsPanel.querySelectorAll('.password-requirements__item[data-rule]'))
        {
            item.hidden = !(item.dataset.rule in this.activeRules);
        }

        if (this.activeRules.MinimumLength)
        {
            this.requirementsPanel.querySelector('.password-requirements__min-length').textContent = await Localisation.translate(
                "At least {count} characters",
                { "{count}": this.activeRules.MinimumLength }
            );
        }

        this.requirementsPanel.hidden = false;
        this.updateRequirements();
    }

    unmetRules(password)
    {
        return Object.entries(this.activeRules)
            .filter(([ruleName, settingValue]) => !SetInitialPasswordFormHandler.RULES[ruleName](password, settingValue))
            .map(([ruleName]) => ruleName);
    }




    updateRequirements()
    {
        if (this.requirementsPanel.hidden) return;

        const password = this.newPasswordField.value;
        const unmet = this.unmetRules(password);

        for (const item of this.requirementsPanel.querySelectorAll('.password-requirements__item[data-rule]'))
        {
            if (item.hidden) continue;

            let state = 'pending';
            if (password !== '')
            {
                state = unmet.includes(item.dataset.rule) ? 'unmet' : 'met';
            }
            this.setItemState(item, state);
        }

        const allMet = password !== '' && unmet.length === 0;
        if (password !== '' && allMet !== this.lastAllMet)
        {
            this.requirementsSummary.textContent = SetInitialPasswordFormHandler.text(allMet ? 'AllMet' : 'NotAllMet');
        }
        this.lastAllMet = password === '' ? null : allMet;
    }

    updateMatch()
    {
        const confirm = this.confirmPasswordField.value;
        this.matchPanel.hidden = (confirm === '');
        if (confirm === '') return;

        const item = this.matchPanel.querySelector('.password-requirements__item');
        this.setItemState(item, confirm === this.newPasswordField.value ? 'met' : 'unmet');
    }

    setItemState(item, state)
    {
        item.classList.remove('is-pending', 'is-met', 'is-unmet');
        item.classList.add(`is-${state}`);

        const iconClasses = SetInitialPasswordFormHandler.ICON_CLASSES;
        const icon = item.querySelector('.password-requirements__icon');
        icon.classList.remove(...Object.values(iconClasses).filter(Boolean));
        if (iconClasses[state]) icon.classList.add(iconClasses[state]);

        const stateText = item.querySelector('.password-requirements__state');
        if (stateText)
        {
            stateText.textContent = (state === 'pending') ? '' : SetInitialPasswordFormHandler.text(state === 'met' ? 'Met' : 'NotMet');
        }
    }




    async handleSubmit(e)
    {
        e.preventDefault();
        this.clearAllErrors();

        if (!await this.validateForm())
        {
            return;
        }

        this.setLoadingState(true);

        try
        {
            const authCtrl = new AuthenticationController();
            const [statusCode, response] = await authCtrl.SetPassword(
                this.token,
                this.newPasswordField.value
            );

            if (statusCode !== 200)
            {
                console.error('Set password error:', statusCode, response);

                const detail = (typeof response === 'string') ? response : (response?.detail ?? '');
                if (statusCode === 400 && /token/i.test(detail))
                {
                    this.form.style.display = 'none';
                    this.tokenErrorMessage.style.display = 'block';
                    return;
                }

                if (statusCode === 400 && detail)
                {
                    this.showFieldError('NewPassword', await Localisation.translate(detail));
                    this.newPasswordField.focus();
                    return;
                }

                new ToastNotification(await Localisation.translate("Failed to set password. Please try again."), 'alert-circle', 'error');
                return;
            }

            new ToastNotification(await Localisation.translate("Password set successfully. You can now log in."), 'check-circle', 'success');

            // brief pause so they see the toast, then redirect
            setTimeout(() => {
                window.location.href = '/login';
            }, 1500);
        }
        catch (error)
        {
            console.error('Set password error:', error);
            new ToastNotification(await Localisation.translate("Failed to set password. Please try again."), 'alert-circle', 'error');
        }
        finally
        {
            this.setLoadingState(false);
        }
    }

    async validateForm()
    {
        let isValid = true;
        const password = this.newPasswordField.value;
        const confirm = this.confirmPasswordField.value;
        const meetsPolicy = this.unmetRules(password).length === 0;

        if (!password)
        {
            this.showFieldError('NewPassword', await Localisation.translate("Password is required"));
            isValid = false;
        }
        else if (!meetsPolicy)
        {
            this.showFieldError('NewPassword', await Localisation.translate(SetInitialPasswordFormHandler.TEXT.NotAllMet));
            this.updateRequirements();
            isValid = false;
        }

        if (!confirm)
        {
            this.showFieldError('ConfirmPassword', await Localisation.translate("Please confirm your password"));
            isValid = false;
        }
        else if (password !== confirm)
        {
            this.showFieldError('ConfirmPassword', await Localisation.translate("Passwords do not match"));
            isValid = false;
        }

        if (!isValid)
        {
            (password && meetsPolicy ? this.confirmPasswordField : this.newPasswordField).focus();
        }

        return isValid;
    }

    setLoadingState(loading)
    {
        const buttonText = this.submitButton.querySelector('.button-text');
        const spinner = this.submitButton.querySelector('.loading-spinner');

        this.submitButton.disabled = loading;
        buttonText.style.display = loading ? 'none' : 'inline';
        spinner.style.display = loading ? 'inline' : 'none';
    }

    showFieldError(fieldName, message)
    {
        const errorElement = document.getElementById(`ErrorReadout-${fieldName}`);
        if (errorElement)
        {
            errorElement.textContent = message;
            errorElement.style.display = 'block';
        }
    }

    clearFieldError(fieldName)
    {
        const errorElement = document.getElementById(`ErrorReadout-${fieldName}`);
        if (errorElement)
        {
            errorElement.style.display = 'none';
            errorElement.textContent = '';
        }
    }

    clearAllErrors()
    {
        this.clearFieldError('NewPassword');
        this.clearFieldError('ConfirmPassword');
    }
}

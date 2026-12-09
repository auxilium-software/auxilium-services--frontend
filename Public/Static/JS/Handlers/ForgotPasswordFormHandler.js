class ForgotPasswordFormHandler
{
    constructor()
    {
        this.form = document.getElementById('ForgotPasswordForm');
        this.sentPanel = document.getElementById('ForgotPasswordSent');
        this.submitButton = document.getElementById('ForgotPasswordButton');
        this.emailField = document.getElementById('email_address');
        this.formReadout = document.getElementById('ErrorReadout-ForgotPasswordForm');

        this.busy = false;

        this.form.addEventListener('submit', (e) => this.handleSubmit(e));
        this.emailField.addEventListener('input', () => {
            this.clearFieldError('EmailAddress');
            this.clearFormError();
        });
        this.emailField.addEventListener('blur', () => this.validateEmail());

        this.emailField.focus();
    }

    async handleSubmit(e)
    {
        e.preventDefault();

        if (this.busy)
        {
            return;
        }

        this.clearFormError();
        this.setLoadingState(true);

        try
        {
            if (!await this.validateEmail())
            {
                return;
            }

            const recaptchaToken = await this.getReCaptchaToken();

            if (!recaptchaToken)
            {
                await this.showFormError(
                    await Localisation.translate('Security verification is unavailable. Please refresh the page and try again.')
                );
                return;
            }

            const authCtrl = new AuthenticationController();
            const [statusCode, response] = await authCtrl.RequestPasswordReset(
                this.emailField.value.trim(),
                recaptchaToken
            );

            if (typeof statusCode !== 'number' || statusCode < 200 || statusCode >= 300)
            {
                console.error('Forgot password error:', statusCode, response);
                await this.showFormError(
                    await Localisation.translate('Something went wrong sending the reset link. Please try again.')
                );
                return;
            }

            // the API answers the same way whether or not the address has an account
            this.form.style.display = 'none';
            this.sentPanel.style.display = 'block';
        }
        catch (error)
        {
            console.error('Forgot password error:', error);
            await this.showFormError(
                await Localisation.translate('Something went wrong sending the reset link. Please try again.')
            );
        }
        finally
        {
            this.setLoadingState(false);
        }
    }

    async validateEmail()
    {
        const email = this.emailField.value.trim();

        if (!email)
        {
            this.showFieldError('EmailAddress', await Localisation.translate('Email address is required'));
            return false;
        }

        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))
        {
            this.showFieldError('EmailAddress', await Localisation.translate('Please enter a valid email address'));
            return false;
        }

        this.clearFieldError('EmailAddress');
        return true;
    }

    async getReCaptchaToken()
    {
        if (typeof RECAPTCHA_SITE_KEY === 'undefined' || !RECAPTCHA_SITE_KEY
            || typeof grecaptcha === 'undefined' || typeof grecaptcha.execute !== 'function')
        {
            return null;
        }

        if (typeof grecaptcha.ready === 'function')
        {
            await new Promise((resolve) => grecaptcha.ready(resolve));
        }

        return await grecaptcha.execute(RECAPTCHA_SITE_KEY, { action: 'forgot_password' });
    }

    setLoadingState(loading)
    {
        this.busy = loading;

        const buttonText = this.submitButton.querySelector('.button-text');
        const spinner = this.submitButton.querySelector('.loading-spinner');

        this.submitButton.disabled = loading;
        buttonText.style.display = loading ? 'none' : 'inline';
        spinner.style.display = loading ? 'inline' : 'none';
    }

    async showFormError(message)
    {
        this.formReadout.textContent = message;
        this.formReadout.style.display = 'block';
    }

    clearFormError()
    {
        this.formReadout.style.display = 'none';
        this.formReadout.textContent = '';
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
}


function initialiseForgotPasswordFormHandler()
{
    if (!document.getElementById('ForgotPasswordForm'))
    {
        return;
    }

    window.forgotPasswordFormHandler = new ForgotPasswordFormHandler();
}

if (document.readyState === 'loading')
{
    document.addEventListener('DOMContentLoaded', initialiseForgotPasswordFormHandler, { once: true });
}
else
{
    initialiseForgotPasswordFormHandler();
}

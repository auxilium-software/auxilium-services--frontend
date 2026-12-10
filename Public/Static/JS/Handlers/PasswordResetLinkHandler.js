class PasswordResetLinkHandler
{
    constructor()
    {
        this.requestPanel = document.getElementById('PasswordResetLinkRequest');
        this.sentPanel = document.getElementById('PasswordResetLinkSent');
        this.button = document.getElementById('PasswordResetLinkButton');
        this.readout = document.getElementById('ErrorReadout-PasswordResetLink');

        this.busy = false;

        this.button.addEventListener('click', () => this.handleClick());
    }

    async handleClick()
    {
        if (this.busy)
        {
            return;
        }

        this.clearError();
        this.setLoadingState(true);

        try
        {
            const authCtrl = new AuthenticationController();
            const [statusCode, response] = await authCtrl.SendMyPasswordResetLink();

            if (statusCode === 429)
            {
                await this.showError(
                    response?.detail
                    ?? await Localisation.translate('We sent you a link a few minutes ago. Please check your inbox and spam folder before asking for another.')
                );
                return;
            }

            if (typeof statusCode !== 'number' || statusCode < 200 || statusCode >= 300)
            {
                console.error('Password reset link error:', statusCode, response);
                await this.showError(
                    await Localisation.translate('Something went wrong sending the link. Please try again.')
                );
                return;
            }

            this.requestPanel.style.display = 'none';
            this.sentPanel.style.display = 'block';
        }
        catch (error)
        {
            console.error('Password reset link error:', error);
            await this.showError(
                await Localisation.translate('Something went wrong sending the link. Please try again.')
            );
        }
        finally
        {
            this.setLoadingState(false);
        }
    }

    setLoadingState(loading)
    {
        this.busy = loading;

        const buttonText = this.button.querySelector('.button-text');
        const spinner = this.button.querySelector('.loading-spinner');

        this.button.disabled = loading;
        buttonText.style.display = loading ? 'none' : 'inline';
        spinner.style.display = loading ? 'inline' : 'none';
    }

    async showError(message)
    {
        this.readout.textContent = message;
        this.readout.style.display = 'block';
    }

    clearError()
    {
        this.readout.style.display = 'none';
        this.readout.textContent = '';
    }
}


function initialisePasswordResetLinkHandler()
{
    if (!document.getElementById('PasswordResetLinkButton'))
    {
        return;
    }

    window.passwordResetLinkHandler = new PasswordResetLinkHandler();
}

if (document.readyState === 'loading')
{
    document.addEventListener('DOMContentLoaded', initialisePasswordResetLinkHandler, { once: true });
}
else
{
    initialisePasswordResetLinkHandler();
}

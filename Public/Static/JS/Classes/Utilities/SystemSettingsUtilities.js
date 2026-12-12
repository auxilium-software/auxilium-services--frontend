class SystemSettingsUtilities
{
    static #apiInteractions = new APIInteractions();

    static async getSystemSettingByKey(systemSettingKey)
    {
        const [status, payload] = await SystemSettingsUtilities.#apiInteractions.API_GET(
            `/api/v3/system-settings/visible/${systemSettingKey}`
        );

        if (status === 200)
        {
            return payload.value;
        }

        throw new DOMException("SystemSettingsUtilities: response is not 200.");
    }
    static async getVisibleSystemSettings()
    {
        const [status, payload] = await SystemSettingsUtilities.#apiInteractions.API_GET(
            `/api/v3/system-settings/visible`
        );

        if (status !== 200 || !Array.isArray(payload))
        {
            throw new DOMException("SystemSettingsUtilities: response is not 200.");
        }

        const settings = {};
        for (const setting of payload)
        {
            settings[setting.key] = setting.value;
        }
        return settings;
    }
}

class CaseController {
    #APIInstance = null;
    #lastErrorDetail = null;
    static #userLookups = null;

    constructor() {
        this.#APIInstance = new APIInteractions();
    }

    get LastErrorDetail()
    {
        return this.#lastErrorDetail;
    }

    async GetAllCases_DontDoThisLol()
    {
        let allCases = [];

        let pageNumber = 1;
        const pageSize = 1000;

        while (true)
        {
            const [statusCode, payload] = await this.#APIInstance.API_GET(
                `/api/v3/cases?page=${pageNumber}&pageSize=${pageSize}`,
            );
            if(statusCode === 200)
            {
                for (const temp of payload['cases'])
                {
                    allCases.push(temp);
                }
                pageNumber ++;
                if(payload['hasMore'] !== true)
                {
                    break;
                }
            }
            else
            {
                return false;
            }
        }

        return allCases;
    }

    async GetAllMyCases_DontDoThisLol()
    {
        let allCases = [];

        let pageNumber = 1;
        const pageSize = 500;

        while (true)
        {
            const [statusCode, payload] = await this.#APIInstance.API_GET(
                `/api/v3/cases/mine?page=${pageNumber}&pageSize=${pageSize}`,
            );
            if(statusCode === 200)
            {
                for (const temp of payload['cases'])
                {
                    allCases.push(temp);
                }
                pageNumber ++;
                if(payload['hasMore'] !== true)
                {
                    break;
                }
            }
            else
            {
                return false;
            }
        }

        return allCases;
    }

    async GetAllAssignedCases_DontDoThisLol()
    {
        let allCases = [];

        let pageNumber = 1;
        const pageSize = 500;

        while (true)
        {
            const [statusCode, payload] = await this.#APIInstance.API_GET(
                `/api/v3/cases/assigned?page=${pageNumber}&pageSize=${pageSize}`,
            );
            if(statusCode === 200)
            {
                for (const temp of payload['cases'])
                {
                    allCases.push(temp);
                }
                pageNumber ++;
                if(payload['hasMore'] !== true)
                {
                    break;
                }
            }
            else
            {
                return false;
            }
        }

        return allCases;
    }

    async GetClientSummaries(caseItem)
    {
        const clientIds = Array.isArray(caseItem?.clients) ? caseItem.clients : [];

        if (Array.isArray(caseItem?.clientSummaries) && caseItem.clientSummaries.length > 0)
        {
            console.log(caseItem.clientSummaries);
            return caseItem.clientSummaries.map(summary => ({
                id: summary.id,
                fullName: summary.fullName || null
            }));
        }

        CaseController.#userLookups ??= new Map();
        const userController = new UserController();

        return await Promise.all(clientIds.map(async (clientId) => {
            if (!CaseController.#userLookups.has(clientId))
            {
                CaseController.#userLookups.set(clientId, userController.GetSingleUser(clientId).catch(() => null));
            }

            const user = await CaseController.#userLookups.get(clientId);
            return {
                id: clientId,
                fullName: user?.fullName || null
            };
        }));
    }

    async GetSingleCase(caseID)
    {
        const [statusCode, payload] = await this.#APIInstance.API_GET(
            `/api/v3/cases/${caseID}`,
        );
        return statusCode === 200 ? payload : false;
    }

    async GetCasesPage(page = 1, pageSize = 50, sortBy = 'createdAt', sortOrder = 'desc', search = '', status = '')
    {
        const parameters = new URLSearchParams({
            page: page,
            pageSize: pageSize,
            sortBy: sortBy,
            sortOrder: sortOrder,
        });

        if (search) parameters.set('search', search);
        if (status) parameters.set('status', status);

        const [statusCode, payload] = await this.#APIInstance.API_GET(
            `/api/v3/cases?${parameters.toString()}`,
        );
        return statusCode === 200 ? payload : false;
    }

    static DeletionMode = Object.freeze({
        Scheduled: 'Scheduled',
        Immediate: 'Immediate',
    });

    async DeleteCase(caseID, totpCode, justification, mode = CaseController.DeletionMode.Scheduled)
    {
        const [statusCode, payload] = await this.#APIInstance.API_DELETE(
            `/api/v3/cases/${caseID}`,
            totpCode,
            { justification: justification, mode: mode },
        );

        if (statusCode === 200 || statusCode === 202)
        {
            this.#lastErrorDetail = null;
            return payload;
        }

        this.#lastErrorDetail = payload?.detail ?? null;
        return null;
    }

    async RestoreCase(caseID)
    {
        const [statusCode, payload] = await this.#APIInstance.API_DELETE(`/api/v3/cases/${caseID}/deletion`);

        this.#lastErrorDetail = statusCode === 204 ? null : (payload?.detail ?? null);
        return statusCode === 204;
    }

    async ListPendingCaseDeletions()
    {
        const [statusCode, payload] = await this.#APIInstance.API_GET('/api/v3/cases/pending_deletions');
        return statusCode === 200 && Array.isArray(payload) ? payload : [];
    }

    async PreviewCaseMerge(survivorCaseID, duplicateCaseID)
    {
        return await this.#APIInstance.API_POST(
            `/api/v3/cases/${survivorCaseID}/merge/preview`,
            { duplicateCaseId: duplicateCaseID },
        );
    }

    async MergeCases(survivorCaseID, duplicateCaseID, fingerprint, fieldChoices, justification, totpCode)
    {
        return await this.#APIInstance.API_POST(
            `/api/v3/cases/${survivorCaseID}/merge`,
            {
                duplicateCaseId: duplicateCaseID,
                fingerprint: fingerprint,
                fieldChoices: fieldChoices,
                justification: justification,
            },
            totpCode,
        );
    }
}

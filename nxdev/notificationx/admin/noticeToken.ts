import nxHelper from "../core/functions";

/**
 * Signed ID list for a Cross Domain Notice snippet, so notifications with page
 * or login rules show on the other site. Resolves to '' when it can't be had
 * (no right to edit, request failed); the snippet then still shows the
 * notifications without such rules.
 */
export const fetchNoticeToken = (ids: number[]): Promise<string> => {
    if (!ids?.length) {
        return Promise.resolve("");
    }
    return Promise.resolve(nxHelper.post("notice-token", { ids }))
        .then((res: any) => (typeof res?.token === "string" ? res.token : ""))
        .catch(() => "");
};

/** The snippet data with the token in `rest.nx_token`, where the front end reads it. */
export const withNoticeToken = (data: any, token: string) => {
    if (!token) {
        return data;
    }
    return { ...data, rest: { ...(data?.rest || {}), nx_token: token } };
};

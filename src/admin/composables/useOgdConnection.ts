import { useOgdApi } from "./useOgdApi";
import { setApiKey } from "../state/connection";
import type { ConnectionResponse, OAuthStartResponse } from "../types";

export function useOgdConnection() {
  const api = useOgdApi();

  async function startOAuth() {
    const payload = await api.request<OAuthStartResponse>("connection/oauth/start", {
      method: "POST",
    });

    window.location.assign(payload.data.authorize_url);
  }

  async function disconnect() {
    await api.request<ConnectionResponse>("connection", {
      method: "DELETE",
    });

    setApiKey("");
  }

  return {
    loading: api.loading,
    error: api.error,
    startOAuth,
    disconnect,
  };
}

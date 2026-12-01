import axios from "axios";
import { setupAxiosLoading } from "../lib/loading";

export const URL_BASE = "https://api-whatsapp-production-d1df.up.railway.app/";

const api = axios.create({
    baseURL: URL_BASE,
    withCredentials: true,
    headers: {
        "Accept": "application/json",
        "Content-Type": "application/json",
    }
});

// Interceptor para manejo de autenticación 401
api.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            localStorage.removeItem("token");
            window.location.href = "/login";
        }
        return Promise.reject(error);
    }
);

// Conectar interceptores globales de carga
setupAxiosLoading(api);

export default api;

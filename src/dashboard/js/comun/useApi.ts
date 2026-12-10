import { API_RESPONSE_CODES } from '@/dashboard/js/constants';
import { showErrorResponse, versaFetch } from '@/dashboard/js/functions';
import type { VersaFetchResponse, VersaParamsFetch } from '@/dashboard/types/versaTypes';

/** POST/PUT con JSON; muestra el error del servidor y devuelve null si falla. */
export const enviarJson = (url: string, method: string, data: object): Promise<VersaFetchResponse | null> =>
    enviar(url, method, data, {});

/** POST de archivos (multipart); muestra el error del servidor y devuelve null si falla. */
export const enviarArchivos = async (
    url: string,
    archivos: File[] | FormData,
    campo = 'archivos',
): Promise<VersaFetchResponse | null> => {
    const datos = archivos instanceof FormData ? archivos : new FormData();
    if (!(archivos instanceof FormData)) {
        for (const a of archivos) {
            datos.append(`${campo}[]`, a, a.name);
        }
    }
    const respuesta = await versaFetch({
        url,
        method: 'POST',
        data: datos,
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    } as VersaParamsFetch);
    if (respuesta.success !== API_RESPONSE_CODES.SUCCESS) {
        showErrorResponse(respuesta);
        return null;
    }
    return respuesta;
};

/** POST con Idempotency-Key: reintentarlo con la misma clave devuelve lo mismo en vez de crear otro. */
export const enviarConClave = (url: string, data: object, clave: string): Promise<VersaFetchResponse | null> =>
    enviar(url, 'POST', data, { 'Idempotency-Key': clave });

// eslint-disable-next-line max-params -- interna: las dos de arriba son la API
const enviar = async (
    url: string,
    method: string,
    data: object,
    cabeceras: Record<string, string>,
): Promise<VersaFetchResponse | null> => {
    const respuesta = await versaFetch({
        url,
        method,
        data,
        headers: { 'Content-Type': 'application/json', ...cabeceras },
    } as VersaParamsFetch);
    if (respuesta.success !== API_RESPONSE_CODES.SUCCESS) {
        showErrorResponse(respuesta);
        return null;
    }
    return respuesta;
};

/** GET; null si falla (sin alerta: lo decide quien llama). */
export const obtener = async (url: string): Promise<VersaFetchResponse | null> => {
    const respuesta = await versaFetch({ url, method: 'GET' });
    return respuesta.success === API_RESPONSE_CODES.SUCCESS ? respuesta : null;
};

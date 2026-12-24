import { $dom } from '@/dashboard/js/composables/dom';
import { API_RESPONSE_CODES } from '@/dashboard/js/constants';
import { getPanelUrl, versaAlert, versaFetch } from '@/dashboard/js/functions';
import type { VersaFetchResponse, VersaParamsFetch } from '@/dashboard/types/versaTypes';

/*
 * Segundo paso del ingreso, para quien activó la verificación en dos pasos: cambia el formulario de la clave por el del
 * código. En login.ts, con la respuesta correcta de la clave:
 *
 *     if (data.data?.dos_pasos) { pedirCodigo(formulario, entrar); return; }
 */
export const pedirCodigo = (formulario: HTMLFormElement, entrar: (data: VersaFetchResponse) => void): void => {
    // Mismo aspecto que el formulario de la clave, sin repetir sus clases aquí
    const claseDe = (selector: string): string => formulario.querySelector(selector)?.className ?? '';

    const etiqueta = document.createElement('label');
    etiqueta.htmlFor = 'codigo';
    etiqueta.className = claseDe('label[for="email"]');
    etiqueta.textContent = 'Código de verificación';

    const campo = document.createElement('input');
    Object.assign(campo, {
        id: 'codigo',
        name: 'codigo',
        type: 'text',
        inputMode: 'numeric',
        autocomplete: 'one-time-code',
        maxLength: 11,
        required: true,
        className: claseDe('#email'),
    });
    campo.setAttribute('aria-describedby', 'codigoAyuda');

    const ayuda = document.createElement('p');
    ayuda.id = 'codigoAyuda';
    ayuda.className = 'mt-2 text-sm text-gray-400';
    ayuda.textContent = 'Ábrelo en tu app de códigos. ¿Sin el teléfono? Escribe un código de recuperación.';

    const verificar = document.createElement('button');
    verificar.type = 'submit';
    verificar.className = claseDe('#login');
    verificar.textContent = 'Verificar';

    const volver = document.createElement('button');
    volver.type = 'button';
    volver.className = 'inline-block py-1.5 text-sm text-brand hover:underline';
    volver.textContent = 'Usar otra cuenta';
    volver.addEventListener('click', () => globalThis.location.reload());

    const grupo = document.createElement('div');
    grupo.append(etiqueta, campo, ayuda);
    const botones = document.createElement('div');
    botones.className = 'flex flex-wrap items-center justify-between gap-3 pt-2';
    botones.append(verificar, volver);
    const formCodigo = document.createElement('form');
    formCodigo.id = 'formCodigo';
    formCodigo.className = 'space-y-5';
    formCodigo.append(grupo, botones);

    const csrf = new FormData(formulario).get('_csrf_token');
    formCodigo.addEventListener('submit', async event => {
        event.preventDefault();
        verificar.disabled = true;
        const datos = new FormData(formCodigo);
        datos.append('_csrf_token', String(csrf ?? ''));
        const data = await versaFetch({
            url: `/${getPanelUrl()}/login/codigo`,
            method: 'POST',
            data: datos,
        } as VersaParamsFetch);
        verificar.disabled = false;
        if (API_RESPONSE_CODES.ERROR !== data.success) {
            entrar(data);
            return;
        }
        versaAlert({
            title: 'Verificación',
            message: data.message,
            type: 'error',
            callback: () => (data.data?.reiniciar ? globalThis.location.reload() : campo.select()),
        });
    });

    $dom('#alert')?.replaceChildren();
    formulario.hidden = true;
    formulario.after(formCodigo);
    campo.focus();
};

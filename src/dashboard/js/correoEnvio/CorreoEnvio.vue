<script setup lang="ts">
    import { inject, onMounted, ref, type Ref } from 'vue';

    import { API_RESPONSE_CODES } from '@/dashboard/js/constants';
    import { showErrorResponse, versaFetch, VersaToast } from '@/dashboard/js/functions';

    // Cuenta SMTP de la empresa: los correos de sus módulos salen desde ella y las respuestas le llegan a ella.
    const csrf_token = inject<Ref<string>>('csrf_token', ref(''));
    const panelUrl = inject<string>('panelUrl', '');
    const API = `/${panelUrl}/correo-envio/api`;

    const INPUT =
        'bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-brand/30 focus:border-brand block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-brand/30 dark:focus:border-brand';
    const LABEL = 'block mb-2 text-sm font-medium text-gray-900 dark:text-white';
    const BTN_SAVE =
        'text-white bg-green-700 hover:bg-green-800 focus:ring-4 focus:outline-hidden focus:ring-brand/30 font-medium rounded-lg text-sm px-5 py-2.5 text-center inline-flex items-center dark:bg-green-600 dark:hover:bg-green-700 dark:focus:ring-green-800 disabled:opacity-50';
    const BTN_SECONDARY =
        'text-gray-900 bg-white border border-gray-300 hover:bg-gray-100 focus:ring-4 focus:outline-hidden focus:ring-gray-100 font-medium rounded-lg text-sm px-5 py-2.5 inline-flex items-center gap-2 dark:bg-gray-800 dark:text-white dark:border-gray-600 dark:hover:bg-gray-700 dark:focus:ring-gray-700';

    /** GET (sin data) o POST con JSON; si falla, muestra el error del servidor en los POST y devuelve null. */
    const llamar = async (url: string, data?: object) => {
        const r = await versaFetch(
            data === undefined
                ? { url, method: 'GET' }
                : { url, method: 'POST', headers: { 'Content-Type': 'application/json' }, data },
        );
        if (r.success !== API_RESPONSE_CODES.SUCCESS) {
            if (data !== undefined) {
                showErrorResponse(r as { message: string });
            }
            return null;
        }
        return r;
    };

    const form = ref({ activo: false, host: '', puerto: 587, seguridad: 'tls', usuario: '', password: '', nombre: '' });
    const guardando = ref(false);
    const probando = ref(false);

    const PROVEEDORES = [
        { nombre: 'Gmail / Google Workspace', host: 'smtp.gmail.com', puerto: 587, seguridad: 'tls' },
        { nombre: 'Outlook / Microsoft 365', host: 'smtp.office365.com', puerto: 587, seguridad: 'tls' },
    ];

    const cargar = async () => {
        const r = await llamar(API);
        if (r) {
            form.value = { ...form.value, ...(r.data as typeof form.value) };
        }
    };

    const guardar = async () => {
        guardando.value = true;
        const r = await llamar(API, { ...form.value, csrf_token: csrf_token.value });
        guardando.value = false;
        if (r) {
            VersaToast.fire({ title: String(r.message), icon: 'success' });
            await cargar();
        }
    };

    const probar = async () => {
        probando.value = true;
        const r = await llamar(`${API}/probar`, { csrf_token: csrf_token.value });
        probando.value = false;
        if (r) {
            VersaToast.fire({ title: String(r.message), icon: 'success' });
        }
    };

    onMounted(cargar);
</script>

<template>
    <div class="max-w-3xl mx-auto p-4 space-y-4">
        <div>
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                <i class="bi bi-envelope-at-fill text-brand mr-1.5" aria-hidden="true"></i>
                Correo de envío
            </h2>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Los correos de tus módulos (los avisos que tus módulos envían a tus clientes) salen desde tu cuenta, y
                cuando tus clientes responden, la respuesta llega a tu casilla. Mientras no la actives, salen desde la
                cuenta del servicio.
            </p>
        </div>

        <form
            class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl p-5 space-y-4"
            @submit.prevent="guardar">
            <label class="flex items-center gap-2 text-sm font-medium text-gray-900 dark:text-white">
                <input v-model="form.activo" type="checkbox" class="w-4 h-4 rounded" />
                Enviar los correos de mis módulos desde esta cuenta
            </label>

            <div class="flex flex-wrap gap-2 text-xs">
                <span class="text-gray-500 dark:text-gray-400">Completar con:</span>
                <button
                    v-for="p in PROVEEDORES"
                    :key="p.host"
                    type="button"
                    class="underline text-brand"
                    @click="Object.assign(form, { host: p.host, puerto: p.puerto, seguridad: p.seguridad })">
                    {{ p.nombre }}
                </button>
            </div>

            <div class="space-y-2 text-sm">
                <details class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                    <summary class="cursor-pointer font-medium text-gray-900 dark:text-white">
                        <i class="bi bi-google mr-1" aria-hidden="true"></i>
                        Cómo usar Gmail o Google Workspace
                    </summary>
                    <ol class="mt-2 ml-5 list-decimal space-y-1 text-gray-600 dark:text-gray-300">
                        <li>
                            Activa la verificación en 2 pasos en tu cuenta de Google (Cuenta de Google → Seguridad →
                            Verificación en 2 pasos). Sin ella Google no deja crear la contraseña del paso siguiente.
                        </li>
                        <li>
                            Crea una contraseña de aplicación en
                            <a
                                href="https://myaccount.google.com/apppasswords"
                                target="_blank"
                                rel="noopener"
                                class="underline text-brand">
                                myaccount.google.com/apppasswords
                            </a>
                            (ponle el nombre que quieras). Google te muestra 16 letras: cópialas, se ven una sola vez.
                        </li>
                        <li>
                            Aquí usa: servidor
                            <code>smtp.gmail.com</code>
                            , puerto
                            <code>587</code>
                            , seguridad TLS, tu correo completo como usuario y esas 16 letras (sin espacios) como
                            contraseña. Tu contraseña normal de Gmail no funciona.
                        </li>
                        <li>
                            Con Google Workspace, si no aparece la opción, pídele al administrador que permita la
                            verificación en 2 pasos y las contraseñas de aplicación.
                        </li>
                        <li>Gmail permite unos 500 correos al día (2.000 con Workspace).</li>
                    </ol>
                </details>
                <details class="rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                    <summary class="cursor-pointer font-medium text-gray-900 dark:text-white">
                        <i class="bi bi-microsoft mr-1" aria-hidden="true"></i>
                        Cómo usar Outlook o Microsoft 365
                    </summary>
                    <ol class="mt-2 ml-5 list-decimal space-y-1 text-gray-600 dark:text-gray-300">
                        <li>
                            Microsoft 365 (correo de empresa): el administrador debe activar «SMTP autenticado» en el
                            buzón (Centro de administración → Usuarios → Usuarios activos → elige el usuario → Correo →
                            Administrar aplicaciones de correo electrónico → marca «SMTP autenticado» → Guardar). Puede
                            tardar hasta una hora en aplicarse.
                        </li>
                        <li>
                            Si la cuenta tiene verificación en 2 pasos, crea una contraseña de aplicación (Mi cuenta →
                            Información de seguridad → Agregar método → Contraseña de aplicación) y úsala aquí.
                        </li>
                        <li>
                            Aquí usa: servidor
                            <code>smtp.office365.com</code>
                            , puerto
                            <code>587</code>
                            , seguridad TLS, tu correo completo como usuario.
                        </li>
                        <li>
                            Las cuentas personales (@outlook.com, @hotmail.com) ya no aceptan este tipo de acceso. Lo
                            mismo pasa en Microsoft 365 si tu organización desactivó la autenticación básica. En esos
                            casos usa Gmail o el correo de tu hosting o dominio.
                        </li>
                    </ol>
                </details>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    ¿Tu correo es del hosting de tu dominio (cPanel, etc.)? Busca los datos «SMTP» o «correo saliente»
                    en tu panel: normalmente el servidor es
                    <code>mail.tudominio.cl</code>
                    , puerto 465 con SSL o 587 con TLS, y tu contraseña normal del correo.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-6 gap-4">
                <div class="sm:col-span-3">
                    <label :class="LABEL" for="smtp-host">Servidor SMTP</label>
                    <input
                        id="smtp-host"
                        v-model.trim="form.host"
                        :class="INPUT"
                        placeholder="smtp.tudominio.cl"
                        required />
                </div>
                <div class="sm:col-span-1">
                    <label :class="LABEL" for="smtp-puerto">Puerto</label>
                    <input
                        id="smtp-puerto"
                        v-model.number="form.puerto"
                        :class="INPUT"
                        type="number"
                        min="1"
                        max="65535"
                        required />
                </div>
                <div class="sm:col-span-2">
                    <label :class="LABEL" for="smtp-seguridad">Seguridad</label>
                    <select id="smtp-seguridad" v-model="form.seguridad" :class="INPUT">
                        <option value="tls">TLS (STARTTLS, puerto 587)</option>
                        <option value="ssl">SSL (puerto 465)</option>
                        <option value="">Sin cifrado</option>
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label :class="LABEL" for="smtp-usuario">Correo (usuario)</label>
                    <input
                        id="smtp-usuario"
                        v-model.trim="form.usuario"
                        :class="INPUT"
                        type="email"
                        placeholder="contacto@tudominio.cl"
                        required />
                </div>
                <div class="sm:col-span-3">
                    <label :class="LABEL" for="smtp-password">Contraseña</label>
                    <input
                        id="smtp-password"
                        v-model="form.password"
                        :class="INPUT"
                        type="password"
                        autocomplete="new-password"
                        required />
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        En Gmail y Microsoft 365 usa una contraseña de aplicación. Se guarda cifrada.
                    </p>
                </div>
                <div class="sm:col-span-6">
                    <label :class="LABEL" for="smtp-nombre">Nombre del remitente</label>
                    <input
                        id="smtp-nombre"
                        v-model.trim="form.nombre"
                        :class="INPUT"
                        maxlength="100"
                        placeholder="Nombre de tu empresa" />
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="submit" :class="BTN_SAVE" :disabled="guardando">Guardar</button>
                <button type="button" :class="BTN_SECONDARY" :disabled="probando" @click="probar">
                    Enviarme un correo de prueba
                </button>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                La prueba usa la cuenta guardada. Si algún día tu servidor rechaza un envío, el aviso sale igual desde
                la cuenta del servicio para que el destinatario no se quede sin él.
            </p>
        </form>
    </div>
</template>

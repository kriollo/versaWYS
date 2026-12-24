<script setup lang="ts">
    import { onMounted, ref } from 'vue';

    import { BTN_PRIMARY, BTN_SECONDARY, INPUT, LABEL } from '@/dashboard/js/comun/ui';
    import { enviarJson, obtener } from '@/dashboard/js/comun/useApi';
    import { getPanelUrl, versaAlert } from '@/dashboard/js/functions';

    // Verificación en dos pasos del usuario en sesión: la activa o desactiva quien quiera, en su perfil
    const API = `/${getPanelUrl()}/dos-pasos/api`;

    // La página de perfil puede no tener #csrf_token: sirve el de cualquier formulario
    const csrf = (): string => document.querySelector<HTMLInputElement>('input[name="_csrf_token"]')?.value ?? '';

    const disponible = ref(false);
    const activa = ref<boolean | null>(null);
    const restantes = ref(0);
    const paso = ref<'nada' | 'clave' | 'qr' | 'codigos' | 'quitar'>('nada');
    const password = ref('');
    const codigo = ref('');
    const qr = ref('');
    const secreto = ref('');
    const nombre = ref('');
    const codigos = ref<string[]>([]);
    const ocupado = ref(false);

    const cargar = async (): Promise<void> => {
        const r = await obtener(API);
        disponible.value = Boolean(r?.data?.disponible);
        activa.value = Boolean(r?.data?.activa);
        restantes.value = Number(r?.data?.restantes ?? 0);
    };
    onMounted(cargar);

    const ir = (destino: typeof paso.value): void => {
        password.value = '';
        codigo.value = '';
        paso.value = destino;
    };

    const enviar = async (accion: string, datos: object): Promise<Record<string, unknown> | null> => {
        ocupado.value = true;
        const r = await enviarJson(`${API}/${accion}`, 'POST', { ...datos, csrf_token: csrf() });
        ocupado.value = false;
        return r ? ((r.data ?? {}) as Record<string, unknown>) : null;
    };

    const iniciar = async (): Promise<void> => {
        const datos = await enviar('iniciar', { password: password.value });
        if (datos) {
            qr.value = String(datos.qr);
            secreto.value = String(datos.secreto);
            nombre.value = String(datos.nombre);
            ir('qr');
        }
    };

    const activar = async (): Promise<void> => {
        const datos = await enviar('activar', { codigo: codigo.value });
        if (datos) {
            codigos.value = datos.codigos as string[];
            qr.value = '';
            secreto.value = '';
            ir('codigos');
            await cargar();
        }
    };

    const desactivar = async (): Promise<void> => {
        if (await enviar('desactivar', { password: password.value, codigo: codigo.value })) {
            ir('nada');
            await cargar();
        }
    };

    const copiar = async (): Promise<void> => {
        await navigator.clipboard.writeText(codigos.value.join('\n'));
        versaAlert({ title: 'Códigos copiados', message: 'Guárdalos fuera de este teléfono.', type: 'success' });
    };
</script>
<template>
    <section
        v-if="activa || disponible"
        class="mt-6 p-4 rounded-lg border border-gray-200 dark:border-gray-700 space-y-4"
        aria-labelledby="tituloDosPasos">
        <div>
            <h2 id="tituloDosPasos" class="text-lg font-semibold text-gray-900 dark:text-white">
                Verificación en dos pasos
                <span
                    class="ml-1 px-2 py-0.5 text-xs font-medium rounded-full"
                    :class="
                        activa
                            ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200'
                            : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200'
                    ">
                    {{ activa ? 'Activada' : 'Desactivada' }}
                </span>
            </h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Al ingresar, además de tu contraseña, pide un código de tu teléfono. Es opcional.
            </p>
        </div>

        <template v-if="paso === 'nada'">
            <button v-if="!activa" type="button" :class="BTN_PRIMARY" @click="ir('clave')">Activar</button>
            <template v-else>
                <p
                    class="text-sm"
                    :class="restantes < 3 ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-400'">
                    Te quedan {{ restantes }} códigos de recuperación.
                    <template v-if="restantes < 3">Desactívala y actívala de nuevo para tener otros 8.</template>
                </p>
                <button type="button" :class="BTN_SECONDARY" @click="ir('quitar')">Desactivar</button>
            </template>
        </template>

        <form v-else-if="paso === 'clave'" class="space-y-4" @submit.prevent="iniciar">
            <div>
                <label for="dosPasosClave" :class="LABEL">Tu contraseña actual</label>
                <input
                    id="dosPasosClave"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :class="INPUT" />
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :class="BTN_PRIMARY" :disabled="ocupado">Continuar</button>
                <button type="button" :class="BTN_SECONDARY" @click="ir('nada')">Cancelar</button>
            </div>
        </form>

        <form v-else-if="paso === 'qr'" class="space-y-4" @submit.prevent="activar">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                1. Escanea este código con Google Authenticator, Microsoft Authenticator u otra app de códigos.
            </p>
            <img :src="qr" alt="Código QR para la app de códigos" class="w-48 h-48 bg-white p-2 rounded-lg" />
            <p class="text-sm text-gray-600 dark:text-gray-400">
                ¿Estás en el mismo teléfono? Escribe esta clave en la app:
                <code class="block mt-1 break-all select-all text-gray-900 dark:text-white">{{ secreto }}</code>
            </p>
            <p class="text-sm text-gray-600 dark:text-gray-400">
                La cuenta aparecerá como «{{ nombre }}». El logo lo elige cada app: si no es el nuestro, puedes
                cambiarlo ahí.
            </p>
            <div>
                <label for="dosPasosCodigo" :class="LABEL">2. Escribe el código de 6 dígitos que muestra</label>
                <input
                    id="dosPasosCodigo"
                    v-model="codigo"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="7"
                    required
                    :class="INPUT" />
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :class="BTN_PRIMARY" :disabled="ocupado">Activar</button>
                <button type="button" :class="BTN_SECONDARY" @click="ir('nada')">Cancelar</button>
            </div>
        </form>

        <div v-else-if="paso === 'codigos'" class="space-y-4">
            <p class="text-sm font-medium text-gray-900 dark:text-white">
                Guarda estos códigos de recuperación: no se vuelven a mostrar. Cada uno sirve una vez para entrar si
                pierdes el teléfono.
            </p>
            <ul class="grid grid-cols-2 gap-2 font-mono text-sm text-gray-900 dark:text-white">
                <li v-for="c in codigos" :key="c" class="select-all">{{ c }}</li>
            </ul>
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="BTN_SECONDARY" @click="copiar">Copiar</button>
                <button
                    type="button"
                    :class="BTN_PRIMARY"
                    @click="
                        codigos = [];
                        ir('nada');
                    ">
                    Ya los guardé
                </button>
            </div>
        </div>

        <form v-else class="space-y-4" @submit.prevent="desactivar">
            <div>
                <label for="dosPasosClave" :class="LABEL">Tu contraseña actual</label>
                <input
                    id="dosPasosClave"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :class="INPUT" />
            </div>
            <div>
                <label for="dosPasosCodigo" :class="LABEL">Código de la app o de recuperación</label>
                <input
                    id="dosPasosCodigo"
                    v-model="codigo"
                    type="text"
                    autocomplete="one-time-code"
                    maxlength="11"
                    required
                    :class="INPUT" />
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" :class="BTN_PRIMARY" :disabled="ocupado">Desactivar</button>
                <button type="button" :class="BTN_SECONDARY" @click="ir('nada')">Cancelar</button>
            </div>
        </form>
    </section>
</template>

<script setup lang="ts">
    import { computed, onMounted, onUnmounted, ref } from 'vue';

    import { enviarJson, obtener } from '@/dashboard/js/comun/useApi';
    import { getPanelUrl } from '@/dashboard/js/functions';

    // La campana de la barra superior: contador, últimas notificaciones y marcar como leídas (del usuario en sesión)
    type Nivel = 'urgente' | 'aviso' | 'info';

    interface Contador {
        no_leidas: number;
        nivel: Nivel | null;
    }

    interface Notificacion {
        id: number;
        tipo: string;
        nivel: Nivel;
        titulo: string;
        mensaje: string | null;
        url: string | null;
        created_at: string;
        resuelta_at: string | null;
        leida: boolean;
    }

    const INTERVALO_MS = 60_000;
    const panelUrl = getPanelUrl();
    const API = `/${panelUrl}/notificaciones/api`;
    const PANEL = `/${panelUrl}/notificaciones`;

    const CLASE_NIVEL: Record<Nivel, string> = {
        urgente: 'bg-red-600 text-white',
        aviso: 'bg-yellow-400 text-yellow-950',
        info: 'bg-blue-600 text-white',
    };

    const contador = ref<Contador>({ no_leidas: 0, nivel: null });
    const ultimas = ref<Notificacion[]>([]);
    const abierta = ref(false);
    const cargandoUltimas = ref(false);

    const sinLeer = computed<number>(() => contador.value.no_leidas);
    const etiqueta = computed<string>(() => (sinLeer.value > 9 ? '9+' : String(sinLeer.value)));
    const textoContador = computed<string>(() =>
        sinLeer.value === 1 ? '1 notificación sin leer' : `${sinLeer.value} notificaciones sin leer`,
    );
    const ariaLabel = computed<string>(() => (sinLeer.value > 0 ? textoContador.value : 'Notificaciones'));
    const claseBadge = computed<string>(() => CLASE_NIVEL[contador.value.nivel ?? 'info']);

    const rtf = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });
    // El created_at llega en hora local del servidor como 'Y-m-d H:i:s'
    const fechaRelativa = (fecha: string): string => {
        const segundos = (new Date(fecha.replace(' ', 'T')).getTime() - Date.now()) / 1000;
        const escalas: [Intl.RelativeTimeFormatUnit, number][] = [
            ['day', 86_400],
            ['hour', 3_600],
            ['minute', 60],
        ];
        for (const [unidad, tamano] of escalas) {
            if (Math.abs(segundos) >= tamano) {
                return rtf.format(Math.round(segundos / tamano), unidad);
            }
        }
        return 'justo ahora';
    };

    // Solo rutas internas del panel: el destino viene de la BD
    const RE_RUTA_INTERNA = /^\/(?![/\\])/;
    const esRutaInterna = (url: string): boolean => RE_RUTA_INTERNA.test(url);

    const cargarContador = async (): Promise<void> => {
        const respuesta = await obtener(`${API}/contador`);
        if (respuesta?.data) {
            contador.value = respuesta.data as Contador;
        }
    };

    const cargarUltimas = async (): Promise<void> => {
        cargandoUltimas.value = true;
        const respuesta = await obtener(`${API}/ultimas`);
        if (respuesta?.data) {
            ultimas.value = respuesta.data as Notificacion[];
        }
        cargandoUltimas.value = false;
    };

    const marcarLeidas = async (ids?: number[]): Promise<boolean> => {
        const respuesta = await enviarJson(`${API}/leidas`, 'PUT', ids ? { ids } : {});
        if (!respuesta) {
            return false;
        }
        await Promise.all([cargarContador(), cargarUltimas()]);
        return true;
    };

    const cerrar = (devolverFoco: boolean = false): void => {
        abierta.value = false;
        if (devolverFoco) {
            document.querySelector<HTMLButtonElement>('[data-campana-boton]')?.focus();
        }
    };

    const alternar = async (): Promise<void> => {
        if (abierta.value) {
            cerrar();
            return;
        }
        abierta.value = true;
        await cargarUltimas();
    };

    const abrirNotificacion = async (n: Notificacion): Promise<void> => {
        if (!n.leida && !(await marcarLeidas([n.id]))) {
            return;
        }
        if (n.url && esRutaInterna(n.url)) {
            window.location.href = n.url;
        }
    };

    const alClicFuera = (evento: MouseEvent): void => {
        const raiz = document.querySelector('[data-campana-raiz]');
        if (abierta.value && raiz && !raiz.contains(evento.target as Node)) {
            cerrar();
        }
    };

    // Solo consulta mientras la pestaña está visible
    let temporizador: number | null = null;
    const pausar = (): void => {
        if (temporizador !== null) {
            window.clearInterval(temporizador);
        }
        temporizador = null;
    };
    const reanudar = (): void => {
        if (document.visibilityState === 'hidden' || temporizador !== null) {
            return;
        }
        temporizador = window.setInterval(cargarContador, INTERVALO_MS);
    };
    const alCambiarVisibilidad = (): void => {
        if (document.visibilityState === 'hidden') {
            pausar();
            return;
        }
        cargarContador();
        reanudar();
    };

    const alMarcarFuera = (): void => {
        cargarContador();
        if (abierta.value) {
            cargarUltimas();
        }
    };
    onMounted(() => {
        cargarContador();
        reanudar();
        window.addEventListener('notificaciones:leidas', alMarcarFuera);
        document.addEventListener('visibilitychange', alCambiarVisibilidad);
        document.addEventListener('click', alClicFuera);
    });

    onUnmounted(() => {
        pausar();
        window.removeEventListener('notificaciones:leidas', alMarcarFuera);
        document.removeEventListener('visibilitychange', alCambiarVisibilidad);
        document.removeEventListener('click', alClicFuera);
    });
</script>
<template>
    <div data-campana-raiz class="relative" @keydown.esc="cerrar(true)">
        <button
            data-campana-boton
            type="button"
            class="relative inline-flex items-center justify-center p-2.5 rounded-lg text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-[#1a1a1a] dark:hover:text-brand focus:outline-hidden focus:ring-4 focus:ring-gray-200 dark:focus:ring-gray-700 transition-all duration-200 cursor-pointer"
            :aria-label="ariaLabel"
            aria-haspopup="true"
            :aria-expanded="abierta ? 'true' : 'false'"
            aria-controls="panelNotificaciones"
            @click="alternar">
            <i class="bi bi-bell text-lg" aria-hidden="true"></i>
            <span
                v-if="sinLeer > 0"
                :class="[
                    'absolute -top-1 -right-1 min-w-5 h-5 px-1 rounded-full text-xs font-bold flex items-center justify-center',
                    claseBadge,
                ]"
                aria-hidden="true">
                {{ etiqueta }}
            </span>
        </button>
        <span class="sr-only" aria-live="polite">{{ sinLeer > 0 ? textoContador : '' }}</span>

        <div
            v-if="abierta"
            id="panelNotificaciones"
            class="absolute right-0 z-50 mt-2 w-80 max-w-[90vw] text-base list-none bg-white rounded-sm shadow-sm dark:bg-[#1a1a1a] border border-gray-100 dark:border-gray-700">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                <p class="text-sm font-bold text-gray-900 dark:text-white">Notificaciones</p>
                <button
                    type="button"
                    class="text-xs font-medium text-brand hover:underline disabled:opacity-50 disabled:no-underline cursor-pointer"
                    :disabled="sinLeer === 0"
                    @click="marcarLeidas()">
                    Marcar todas como leídas
                </button>
            </div>

            <ul class="max-h-96 overflow-y-auto divide-y divide-gray-100 dark:divide-gray-700">
                <li v-for="n in ultimas" :key="n.id">
                    <button
                        type="button"
                        :class="[
                            'w-full flex gap-2 px-4 py-3 text-left hover:bg-gray-100 dark:hover:bg-gray-950 focus:outline-hidden focus:bg-gray-100 dark:focus:bg-gray-950 transition-colors',
                            n.resuelta_at ? 'opacity-60' : '',
                        ]"
                        @click="abrirNotificacion(n)">
                        <span
                            v-if="!n.leida"
                            class="mt-1.5 w-2 h-2 rounded-full bg-brand shrink-0"
                            aria-hidden="true"></span>
                        <span class="min-w-0 flex-1">
                            <span
                                :class="[
                                    'block text-sm font-semibold text-gray-900 dark:text-white truncate',
                                    n.resuelta_at ? 'line-through' : '',
                                ]">
                                {{ n.titulo }}
                            </span>
                            <span v-if="n.mensaje" class="block text-xs text-gray-500 dark:text-gray-400 line-clamp-2">
                                {{ n.mensaje }}
                            </span>
                            <span class="block mt-0.5 text-xs text-gray-400">
                                {{ fechaRelativa(n.created_at) }}
                                <span v-if="!n.leida" class="sr-only">, sin leer</span>
                                <span v-if="n.resuelta_at">· resuelta</span>
                            </span>
                        </span>
                    </button>
                </li>
                <li v-if="!cargandoUltimas && ultimas.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">
                    Sin notificaciones
                </li>
                <li v-if="cargandoUltimas && ultimas.length === 0" class="px-4 py-6 text-center text-sm text-gray-500">
                    Cargando...
                </li>
            </ul>

            <div class="px-4 py-2 text-center border-t border-gray-100 dark:border-gray-700">
                <a :href="PANEL" data-spa class="text-sm font-medium text-brand hover:underline" @click="cerrar()">
                    Ver todas
                </a>
            </div>
        </div>
    </div>
</template>

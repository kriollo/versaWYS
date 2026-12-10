<script setup lang="ts">
    import { computed, onMounted, ref } from 'vue';

    import breadcrumb from '@/dashboard/js/components/breadcrumb.vue';
    import { BTN_SECONDARY, INPUT, LABEL, migas } from '@/dashboard/js/comun/ui';
    import { obtener } from '@/dashboard/js/comun/useApi';
    import { getPanelUrl } from '@/dashboard/js/functions';

    // Framework → Logs: los archivos de versaWYS/logs (kernel, cron y ORM), para revisarlos sin entrar al servidor
    const panelUrl = getPanelUrl();
    const API = `/${panelUrl}/framework/api/logs`;

    interface Archivo {
        archivo: string;
        bytes: number;
        modificado: string;
    }
    interface Entrada {
        fecha: string;
        nivel: string;
        modulo: string;
        mensaje: string;
        datos: Record<string, unknown> | null;
    }

    const archivos = ref<Archivo[]>([]);
    const elegido = ref('');
    const filtro = ref({ nivel: '', buscar: '', limite: 300 });
    const entradas = ref<Entrada[]>([]);
    const resumen = ref({ coinciden: 0, recortado: false });
    const abierta = ref<number | null>(null);
    const cargando = ref(false);

    const NIVELES = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];
    const COLOR: Record<string, string> = {
        DEBUG: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
        INFO: 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
        NOTICE: 'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/50 dark:text-cyan-200',
        WARNING: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/50 dark:text-yellow-200',
    };
    const color = (nivel: string): string =>
        COLOR[nivel] ?? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200';
    const tamano = (b: number): string => {
        if (b < 1024) {
            return `${b} B`;
        }
        if (b < 1048576) {
            return `${(b / 1024).toFixed(1)} KB`;
        }
        return `${(b / 1048576).toFixed(1)} MB`;
    };

    // Cada log es «servicio_AAAA_MM_DD.log» (o con guiones, como los del ORM): se agrupan por servicio y la fecha
    // Se elige aparte, así la lista no crece con los días. Los del ORM van en su carpeta orm/
    const FECHA = /[_-](\d{4})[_-](\d{2})[_-](\d{2})\.log$/;
    interface Servicio {
        clave: string;
        nombre: string;
        archivos: (Archivo & { fecha: string })[];
    }
    const grupos = computed(() => {
        const carpetas = new Map<string, Map<string, Servicio>>();
        for (const a of archivos.value) {
            const carpeta = a.archivo.includes('/') ? (a.archivo.split('/')[0] ?? 'kernel') : 'kernel';
            const m = FECHA.exec(a.archivo);
            const clave = m ? a.archivo.slice(0, m.index) : a.archivo.replace(/\.log$/, '');
            const fecha = m ? `${m[1]}-${m[2]}-${m[3]}` : '';
            const servicios = carpetas.get(carpeta) ?? new Map<string, Servicio>();
            const servicio = servicios.get(clave) ?? { clave, nombre: clave.split('/').pop() ?? clave, archivos: [] };
            servicio.archivos.push({ ...a, fecha });
            servicios.set(clave, servicio);
            carpetas.set(carpeta, servicios);
        }
        // Dentro de cada servicio, la fecha más nueva primero
        return [...carpetas].map(([carpeta, servicios]) => {
            const lista = [...servicios.values()];
            for (const servicio of lista) {
                servicio.archivos = servicio.archivos.toSorted((x, y) => y.archivo.localeCompare(x.archivo));
            }
            return {
                carpeta,
                servicios: lista.toSorted((x, y) => x.nombre.localeCompare(y.nombre)),
            };
        });
    });
    const servicioDe = (archivo: string): string => {
        const m = FECHA.exec(archivo);
        return m ? archivo.slice(0, m.index) : archivo.replace(/\.log$/, '');
    };

    const cargarArchivos = async (): Promise<void> => {
        const r = await obtener(API);
        archivos.value = (r?.data ?? []) as Archivo[];
        if (!archivos.value.some(a => a.archivo === elegido.value)) {
            elegido.value = archivos.value[0]?.archivo ?? '';
        }
    };

    const ver = async (): Promise<void> => {
        if (elegido.value === '') {
            entradas.value = [];
            return;
        }
        cargando.value = true;
        abierta.value = null;
        const q = new URLSearchParams({
            archivo: elegido.value,
            nivel: filtro.value.nivel,
            buscar: filtro.value.buscar,
            limite: String(filtro.value.limite),
        });
        const r = await obtener(`${API}/ver?${q}`);
        entradas.value = (r?.data?.entradas ?? []) as Entrada[];
        resumen.value = { coinciden: Number(r?.data?.coinciden ?? 0), recortado: Boolean(r?.data?.recortado) };
        cargando.value = false;
    };

    const elegir = async (archivo: string): Promise<void> => {
        elegido.value = archivo;
        await ver();
    };
    const recargar = async (): Promise<void> => {
        await cargarArchivos();
        await ver();
    };

    onMounted(recargar);

    const ICONO =
        "<svg class='w-6 h-6 text-gray-800 dark:text-white' aria-hidden='true' xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24'><path stroke='currentColor' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 8h10M9 12h10M9 16h10M5 8h0m0 4h0m0 4h0'/></svg>";
</script>
<template>
    <div class="w-full flex flex-col">
        <breadcrumb title="Logs" :iconSVG="ICONO" :items="migas(panelUrl, ['Framework'], ['Logs'])" />
        <div class="relative shadow-md sm:rounded-lg sm:mx-4 p-3 sm:p-4">
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[16rem_1fr]">
                <!-- Archivos -->
                <nav
                    aria-label="Archivos de log"
                    class="space-y-4 lg:sticky lg:top-20 lg:max-h-[calc(100dvh-7rem)] lg:self-start lg:overflow-y-auto lg:pe-1">
                    <div v-for="g in grupos" :key="g.carpeta">
                        <p class="mb-1 text-xs font-bold uppercase tracking-widest text-gray-500 dark:text-gray-400">
                            {{ g.carpeta }}
                        </p>
                        <ul class="space-y-1">
                            <li v-for="sv in g.servicios" :key="sv.clave">
                                <button
                                    type="button"
                                    :aria-current="servicioDe(elegido) === sv.clave ? 'true' : undefined"
                                    :class="[
                                        'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm transition-colors cursor-pointer',
                                        servicioDe(elegido) === sv.clave
                                            ? 'bg-brand/10 text-brand font-semibold'
                                            : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800',
                                    ]"
                                    @click="elegir(sv.archivos[0]?.archivo ?? '')">
                                    <span class="truncate">{{ sv.nombre }}</span>
                                    <span
                                        v-if="sv.archivos.length > 1"
                                        class="shrink-0 rounded-full bg-gray-100 px-2 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                        {{ sv.archivos.length }}
                                    </span>
                                </button>
                                <!-- Las fechas del servicio elegido -->
                                <div v-if="servicioDe(elegido) === sv.clave" class="mt-1 px-3">
                                    <label :for="`logFecha-${sv.clave}`" class="sr-only">
                                        Fecha de {{ sv.nombre }}
                                    </label>
                                    <select
                                        v-if="sv.archivos.length > 1"
                                        :id="`logFecha-${sv.clave}`"
                                        :value="elegido"
                                        :class="[INPUT, '!py-1.5 text-sm']"
                                        @change="elegir(($event.target as HTMLSelectElement).value)">
                                        <option v-for="a in sv.archivos" :key="a.archivo" :value="a.archivo">
                                            {{ a.fecha || a.archivo }} · {{ tamano(a.bytes) }}
                                        </option>
                                    </select>
                                    <p v-else class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ sv.archivos[0]?.fecha || 'Sin fecha' }} ·
                                        {{ tamano(sv.archivos[0]?.bytes ?? 0) }} · {{ sv.archivos[0]?.modificado }}
                                    </p>
                                </div>
                            </li>
                        </ul>
                    </div>
                    <p v-if="archivos.length === 0" class="text-sm text-gray-500 dark:text-gray-400">
                        No hay archivos de log.
                    </p>
                </nav>

                <!-- Líneas -->
                <section class="min-w-0">
                    <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="ver">
                        <div>
                            <label for="logNivel" :class="LABEL">Nivel</label>
                            <select id="logNivel" v-model="filtro.nivel" :class="INPUT" @change="ver">
                                <option value="">Todos</option>
                                <option v-for="n in NIVELES" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </div>
                        <div class="min-w-48 flex-1">
                            <label for="logBuscar" :class="LABEL">Buscar</label>
                            <input
                                id="logBuscar"
                                v-model="filtro.buscar"
                                type="search"
                                placeholder="Texto, request_id, SQLSTATE..."
                                :class="INPUT" />
                        </div>
                        <div>
                            <label for="logLimite" :class="LABEL">Líneas</label>
                            <select id="logLimite" v-model.number="filtro.limite" :class="INPUT" @change="ver">
                                <option v-for="n in [100, 300, 1000]" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </div>
                        <button type="submit" :class="BTN_SECONDARY">
                            <i class="bi bi-search" aria-hidden="true"></i>
                            Filtrar
                        </button>
                        <button type="button" :class="BTN_SECONDARY" :disabled="cargando" @click="recargar">
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                            Recargar
                        </button>
                    </form>

                    <p class="mb-2 text-sm text-gray-500 dark:text-gray-400" aria-live="polite">
                        <template v-if="cargando">Cargando…</template>
                        <template v-else-if="elegido">
                            {{ elegido }}: {{ resumen.coinciden }} líneas coinciden, se muestran {{ entradas.length }}
                            (las más nuevas primero).
                            <template v-if="resumen.recortado">Solo se leyó el final del archivo (2 MB).</template>
                        </template>
                    </p>

                    <!-- Con su propio scroll: los filtros quedan a la vista mientras se recorren las líneas -->
                    <ul
                        class="max-h-[calc(100dvh-18rem)] min-h-64 overflow-y-auto divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                        <li v-for="(e, i) in entradas" :key="i">
                            <button
                                type="button"
                                class="flex w-full flex-wrap items-start gap-x-3 gap-y-1 px-3 py-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer"
                                :aria-expanded="abierta === i"
                                @click="abierta = abierta === i ? null : i">
                                <span class="font-mono text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                    {{ e.fecha || '—' }}
                                </span>
                                <span :class="['rounded px-1.5 py-0.5 text-xs font-semibold', color(e.nivel)]">
                                    {{ e.nivel }}
                                </span>
                                <span v-if="e.modulo" class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                    {{ e.modulo }}
                                </span>
                                <span class="basis-full break-words text-gray-900 dark:text-white">
                                    {{ e.mensaje }}
                                </span>
                            </button>
                            <pre
                                v-if="abierta === i && e.datos"
                                class="mx-3 mb-3 max-h-96 overflow-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-800 dark:bg-gray-900 dark:text-gray-200"
                                >{{ JSON.stringify(e.datos, null, 2) }}</pre>
                        </li>
                        <li
                            v-if="!cargando && entradas.length === 0"
                            class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                            Sin líneas que mostrar.
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>

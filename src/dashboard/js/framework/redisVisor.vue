<script setup lang="ts">
    import { computed, onMounted, ref } from 'vue';

    import breadcrumb from '@/dashboard/js/components/breadcrumb.vue';
    import { BTN_SECONDARY, INPUT, LABEL, migas } from '@/dashboard/js/comun/ui';
    import { enviarJson, obtener } from '@/dashboard/js/comun/useApi';
    import { getPanelUrl } from '@/dashboard/js/functions';

    // Framework → Redis: explorador de claves del servidor (SCAN paginado, valor tipado con JSON formateado)
    const panelUrl = getPanelUrl();
    const API = `/${panelUrl}/framework/api/redis`;

    interface Clave {
        clave: string;
        tipo: string;
        ttl: number;
        memoria_bytes: number | null;
    }
    interface Resumen {
        claves_total: number;
        memoria_usada: string | null;
        version: string | null;
    }
    interface Detalle {
        clave: string;
        tipo: string;
        ttl: number;
        memoria_bytes: number | null;
        es_json: boolean;
        valor: unknown;
        truncado?: boolean;
    }

    const filtro = ref({ patron: '', tipo: '', limite: 100 });
    const claves = ref<Clave[]>([]);
    const cursor = ref(0);
    const resumen = ref<Resumen | null>(null);
    const detalle = ref<Detalle | null>(null);
    const confirmando = ref('');
    const cargando = ref(false);
    const cargandoMas = ref(false);
    const cargandoDetalle = ref(false);

    const TIPOS = ['string', 'hash', 'list', 'set', 'zset', 'stream'];
    const COLOR: Record<string, string> = {
        string: 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
        hash: 'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/50 dark:text-cyan-200',
        list: 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200',
        set: 'bg-violet-100 text-violet-800 dark:bg-violet-900/50 dark:text-violet-200',
        zset: 'bg-pink-100 text-pink-800 dark:bg-pink-900/50 dark:text-pink-200',
        stream: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
    };
    const colorTipo = (tipo: string): string =>
        COLOR[tipo] ?? 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200';

    const ttlTexto = (ttl: number): string => {
        if (ttl === -2) {
            return '—';
        }
        if (ttl === -1) {
            return 'Sin expiración';
        }
        if (ttl < 60) {
            return `${ttl}s`;
        }
        if (ttl < 3600) {
            return `${Math.round(ttl / 60)} min`;
        }
        if (ttl < 86400) {
            return `${Math.round(ttl / 3600)} h`;
        }
        return `${Math.round(ttl / 86400)} días`;
    };

    const tamano = (b: number | null): string => {
        if (b === null) {
            return '—';
        }
        if (b < 1024) {
            return `${b} B`;
        }
        if (b < 1048576) {
            return `${(b / 1024).toFixed(1)} KB`;
        }
        return `${(b / 1048576).toFixed(1)} MB`;
    };

    // JSON con colores (claves, strings, números y literales), como RedisInsight.
    // El texto se escapa ANTES de resaltar: el HTML lo generamos solo nosotros.
    const valorTexto = computed((): string => {
        if (!detalle.value) {
            return '';
        }
        if (detalle.value.tipo === 'string' && !detalle.value.es_json) {
            return String(detalle.value.valor ?? '');
        }
        return JSON.stringify(detalle.value.valor, null, 2) ?? '';
    });

    const valorHtml = computed((): string => {
        if (!detalle.value || (detalle.value.tipo === 'string' && !detalle.value.es_json)) {
            return '';
        }
        const escapado = valorTexto.value.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
        return escapado.replaceAll(
            /("(?:\\.|[^"\\])*"(\s*:)?|\b(?:true|false|null)\b|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)/g,
            (coincidencia: string, _grupo: string, dosPuntos?: string): string => {
                if (coincidencia.startsWith('"')) {
                    return dosPuntos
                        ? `<span class="text-cyan-700 dark:text-cyan-300">${coincidencia}</span>`
                        : `<span class="text-green-700 dark:text-green-300">${coincidencia}</span>`;
                }
                if (coincidencia === 'true' || coincidencia === 'false' || coincidencia === 'null') {
                    return `<span class="font-semibold text-purple-700 dark:text-purple-300">${coincidencia}</span>`;
                }
                return `<span class="text-orange-600 dark:text-orange-300">${coincidencia}</span>`;
            },
        );
    });

    const buscar = async (reset: boolean): Promise<void> => {
        if (reset) {
            cursor.value = 0;
            claves.value = [];
        }
        if (reset) {
            cargando.value = true;
        } else {
            cargandoMas.value = true;
        }
        const q = new URLSearchParams({
            patron: filtro.value.patron,
            tipo: filtro.value.tipo,
            cursor: String(cursor.value),
            limite: String(filtro.value.limite),
        });
        const r = await obtener(`${API}/claves?${q}`);
        if (reset) {
            cargando.value = false;
        } else {
            cargandoMas.value = false;
        }
        if (!r) {
            return;
        }
        const data = r.data as { claves: Clave[]; cursor: number; resumen: Resumen } | undefined;
        if (!data) {
            return;
        }
        claves.value = reset ? data.claves : [...claves.value, ...data.claves];
        cursor.value = Number(data.cursor ?? 0);
        resumen.value = data.resumen ?? null;
    };

    const ver = async (clave: string): Promise<void> => {
        cargandoDetalle.value = true;
        confirmando.value = '';
        const q = new URLSearchParams({ clave, limite: '200' });
        const r = await obtener(`${API}/ver?${q}`);
        detalle.value = (r?.data ?? null) as Detalle | null;
        cargandoDetalle.value = false;
    };

    const eliminar = async (): Promise<void> => {
        if (!detalle.value || confirmando.value !== detalle.value.clave) {
            return;
        }
        const r = await enviarJson(`${API}/eliminar`, 'POST', { clave: detalle.value.clave });
        if (!r) {
            return;
        }
        detalle.value = null;
        confirmando.value = '';
        await buscar(true);
    };

    onMounted(() => buscar(true));

    const ICONO =
        '<svg class="w-6 h-6" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3" stroke="currentColor" stroke-width="2"/><path stroke="currentColor" stroke-linecap="round" stroke-width="2" d="M4 5v14c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path stroke="currentColor" stroke-linecap="round" stroke-width="2" d="M4 12c0 1.66 3.58 3 8 3s8-1.34 8-3"/></svg>';
</script>
<template>
    <div class="w-full flex flex-col">
        <breadcrumb title="Redis" :iconSVG="ICONO" :items="migas(panelUrl, ['Framework'], ['Redis'])" />
        <div class="relative shadow-md sm:rounded-lg sm:mx-4 p-3 sm:p-4">
            <p v-if="resumen" class="mb-4 text-sm text-gray-500 dark:text-gray-400">
                {{ resumen.claves_total }} claves en la DB · Memoria usada: {{ resumen.memoria_usada ?? '—' }}
                <template v-if="resumen.version">· Redis {{ resumen.version }}</template>
            </p>

            <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="buscar(true)">
                <div class="min-w-56 flex-1">
                    <label for="redisPatron" :class="LABEL">Patrón de clave</label>
                    <input
                        id="redisPatron"
                        v-model="filtro.patron"
                        type="search"
                        placeholder="queue:*, chat_ctx:*, agent:*:tickets..."
                        :class="INPUT" />
                </div>
                <div>
                    <label for="redisTipo" :class="LABEL">Tipo</label>
                    <select id="redisTipo" v-model="filtro.tipo" :class="INPUT">
                        <option value="">Todos</option>
                        <option v-for="t in TIPOS" :key="t" :value="t">{{ t }}</option>
                    </select>
                </div>
                <div>
                    <label for="redisLimite" :class="LABEL">Por página</label>
                    <select id="redisLimite" v-model.number="filtro.limite" :class="INPUT">
                        <option v-for="n in [50, 100, 200, 500]" :key="n" :value="n">{{ n }}</option>
                    </select>
                </div>
                <button type="submit" :class="BTN_SECONDARY" :disabled="cargando">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    Buscar
                </button>
                <button type="button" :class="BTN_SECONDARY" :disabled="cargando" @click="buscar(true)">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    Recargar
                </button>
            </form>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_1fr]">
                <!-- Claves -->
                <section class="min-w-0">
                    <p class="mb-2 text-sm text-gray-500 dark:text-gray-400" aria-live="polite">
                        <template v-if="cargando">Cargando…</template>
                        <template v-else>{{ claves.length }} claves cargadas</template>
                    </p>
                    <ul
                        class="max-h-[calc(100dvh-22rem)] min-h-64 overflow-y-auto divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                        <li v-for="c in claves" :key="c.clave">
                            <button
                                type="button"
                                :aria-current="detalle?.clave === c.clave ? 'true' : undefined"
                                :class="[
                                    'flex w-full flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-left text-sm cursor-pointer',
                                    detalle?.clave === c.clave
                                        ? 'bg-brand/10 font-semibold dark:text-brand'
                                        : 'hover:bg-gray-50 dark:hover:bg-gray-800',
                                ]"
                                @click="ver(c.clave)">
                                <span class="font-mono text-xs break-all text-gray-900 dark:text-white">
                                    {{ c.clave }}
                                </span>
                                <span
                                    :class="['ml-auto rounded px-1.5 py-0.5 text-xs font-semibold', colorTipo(c.tipo)]">
                                    {{ c.tipo }}
                                </span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">TTL {{ ttlTexto(c.ttl) }}</span>
                                <span class="text-xs text-gray-400 dark:text-gray-500">
                                    {{ tamano(c.memoria_bytes) }}
                                </span>
                            </button>
                        </li>
                        <li
                            v-if="!cargando && claves.length === 0"
                            class="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                            Sin claves que mostrar para ese filtro.
                        </li>
                    </ul>
                    <button
                        v-if="cursor > 0"
                        type="button"
                        :class="[BTN_SECONDARY, 'mt-3']"
                        :disabled="cargandoMas"
                        @click="buscar(false)">
                        {{ cargandoMas ? 'Cargando…' : 'Mostrar más' }}
                    </button>
                </section>

                <!-- Detalle -->
                <section class="min-w-0 lg:sticky lg:top-20 lg:self-start">
                    <p v-if="cargandoDetalle" class="text-sm text-gray-500 dark:text-gray-400">Cargando clave…</p>
                    <div
                        v-else-if="!detalle"
                        class="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400">
                        Elegí una clave de la lista para ver su valor.
                    </div>
                    <div v-else>
                        <div class="mb-3 flex flex-wrap items-start gap-2">
                            <h2 class="font-mono text-sm font-bold break-all text-gray-900 dark:text-white">
                                {{ detalle.clave }}
                            </h2>
                            <span
                                :class="[
                                    'ml-auto rounded px-1.5 py-0.5 text-xs font-semibold',
                                    colorTipo(detalle.tipo),
                                ]">
                                {{ detalle.tipo }}
                            </span>
                            <span
                                v-if="detalle.es_json"
                                class="rounded bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">
                                JSON
                            </span>
                        </div>
                        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
                            TTL {{ ttlTexto(detalle.ttl) }} · Memoria {{ tamano(detalle.memoria_bytes) }}
                            <template v-if="detalle.truncado">· valor truncado a 64 KB</template>
                        </p>

                        <div v-if="confirmando !== detalle.clave" class="mb-3">
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-900/30"
                                @click="confirmando = detalle.clave">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                Eliminar clave
                            </button>
                        </div>
                        <div
                            v-else
                            class="mb-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-200">
                            <p class="mb-2">
                                ¿Eliminar «
                                <span class="font-mono break-all">{{ detalle.clave }}</span>
                                »? No se puede deshacer.
                            </p>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg bg-red-600 px-3 py-1.5 font-medium text-white hover:bg-red-700"
                                    @click="eliminar">
                                    Sí, eliminar
                                </button>
                                <button type="button" :class="BTN_SECONDARY" @click="confirmando = ''">Cancelar</button>
                            </div>
                        </div>

                        <pre
                            v-if="detalle.tipo !== 'string' || detalle.es_json"
                            v-html="valorHtml"
                            class="max-h-[calc(100dvh-24rem)] min-h-48 overflow-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-800 dark:bg-gray-900 dark:text-gray-200"></pre>
                        <pre
                            v-else
                            class="max-h-[calc(100dvh-24rem)] min-h-48 overflow-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-800 dark:bg-gray-900 dark:text-gray-200"
                            >{{ detalle.valor }}</pre>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
    import { inject, onMounted, ref } from 'vue';

    import breadcrumb from '@/dashboard/js/components/breadcrumb.vue';
    import lineHr from '@/dashboard/js/components/lineHr.vue';
    import { BTN_PRIMARY, INPUT, LABEL, migas, STAT } from '@/dashboard/js/comun/ui';
    import { enviarJson, obtener } from '@/dashboard/js/comun/useApi';
    import hiloModal from '@/dashboard/js/incidencias/hiloModal.vue';

    // Mesa de ayuda del cliente: levanta incidencias, sigue la conversación y adjunta evidencia
    const panelUrl = inject<string>('panelUrl', '');
    const api = `/${panelUrl}/mesa-de-ayuda/api`;

    interface Incidencia {
        id: number;
        titulo: string;
        estado: string;
        created_at: string;
        updated_at: string;
    }

    const ESTADOS: Record<string, [string, string]> = {
        abierta: ['Abierta', 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900 dark:text-yellow-300'],
        en_curso: ['En curso', 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300'],
        resuelta: ['Resuelta', 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300'],
    };

    const incidencias = ref<Incidencia[]>([]);
    const titulo = ref('');
    const detalle = ref('');
    const creando = ref(false);
    const abierta = ref<number | null>(null);

    const cargar = async (): Promise<void> => {
        const r = await obtener(`${api}/incidencias`);
        incidencias.value = (r?.data as Incidencia[] | undefined) ?? [];
    };

    const crear = async (): Promise<void> => {
        creando.value = true;
        const r = await enviarJson(`${api}/incidencias`, 'POST', {
            titulo: titulo.value.trim(),
            detalle: detalle.value.trim(),
        });
        creando.value = false;
        if (r) {
            titulo.value = '';
            detalle.value = '';
            await cargar();
            abierta.value = Number(r.data?.id ?? 0) || null;
        }
    };

    onMounted(cargar);
</script>
<template>
    <div class="w-full flex flex-col">
        <breadcrumb title="Mesa de ayuda" :items="migas(panelUrl, ['Mesa de ayuda'])" />
        <div class="relative shadow-md sm:rounded-lg sm:mx-4">
            <lineHr />
            <div class="space-y-6 px-4 pb-6">
                <section :class="STAT">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Nueva consulta</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Cuéntanos qué pasó; si ayuda, adjunta la captura en la conversación.
                    </p>
                    <form class="mt-4 space-y-4" @submit.prevent="crear">
                        <div>
                            <label for="incTitulo" :class="LABEL">Título</label>
                            <input id="incTitulo" v-model="titulo" required maxlength="200" :class="INPUT" />
                        </div>
                        <div>
                            <label for="incDetalle" :class="LABEL">Detalle</label>
                            <textarea
                                id="incDetalle"
                                v-model="detalle"
                                required
                                maxlength="5000"
                                rows="3"
                                :class="INPUT"></textarea>
                        </div>
                        <button type="submit" :class="BTN_PRIMARY" :disabled="creando">
                            {{ creando ? 'Enviando…' : 'Enviar a soporte' }}
                        </button>
                    </form>
                </section>

                <section :class="STAT">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Mis incidencias</h2>
                    <ul v-if="incidencias.length" class="mt-3 divide-y divide-gray-100 dark:divide-gray-800">
                        <li v-for="inc in incidencias" :key="inc.id">
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-3 py-3 text-left"
                                @click="abierta = inc.id">
                                <span>
                                    <span class="block text-sm font-medium text-gray-900 dark:text-white">
                                        {{ inc.titulo }}
                                    </span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">
                                        {{ String(inc.updated_at).slice(0, 16).replace('T', ' ') }}
                                    </span>
                                </span>
                                <span
                                    :class="
                                        'px-2 py-0.5 rounded-full text-xs font-medium ' +
                                        (ESTADOS[inc.estado]?.[1] ?? '')
                                    ">
                                    {{ ESTADOS[inc.estado]?.[0] ?? inc.estado }}
                                </span>
                            </button>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                        Aún no tienes incidencias abiertas.
                    </p>
                </section>
            </div>
        </div>

        <hiloModal
            :url="abierta ? `${api}/incidencias/${abierta}` : null"
            @accion="
                e => {
                    if (e.accion === 'closeModal' || e.accion === 'recargar') {
                        abierta = null;
                        cargar();
                    }
                }
            " />
    </div>
</template>

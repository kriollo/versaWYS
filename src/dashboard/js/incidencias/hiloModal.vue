<script setup lang="ts">
    import { ref, watch } from 'vue';

    import modal from '@/dashboard/js/components/modal.vue';
    import modalCabecera from '@/dashboard/js/comun/modalCabecera.vue';
    import modalPie from '@/dashboard/js/comun/modalPie.vue';
    import { INPUT, LABEL } from '@/dashboard/js/comun/ui';
    import { enviarArchivos, enviarJson, obtener } from '@/dashboard/js/comun/useApi';
    import { verPdf } from '@/dashboard/js/comun/visor';
    import evidencia from '@/dashboard/js/incidencias/evidencia.vue';
    import type { AccionData } from '@/dashboard/types/versaTypes';

    // La conversación de una incidencia en un modal; la usan la mesa de ayuda del cliente y el panel del proveedor
    const props = defineProps<{ url: string | null; proveedor?: boolean }>();
    const emit = defineEmits<{ accion: [data: AccionData] }>();

    interface Mensaje {
        id: number;
        autor: string;
        del_proveedor: number | boolean;
        mensaje: string;
        created_at: string;
    }
    interface Adjunto {
        id: number;
        nombre: string;
        mime: string;
    }
    interface Incidencia {
        titulo: string;
        detalle: string;
        estado: string;
        origen: string;
        ocurrencias: number;
        created_at: string;
        mensajes: Mensaje[];
        adjuntos?: Adjunto[];
    }

    const ESTADOS: Record<string, string> = { abierta: 'Abierta', en_curso: 'En curso', resuelta: 'Resuelta' };
    const incidencia = ref<Incidencia | null>(null);
    const mensaje = ref('');
    const archivos = ref<File[]>([]);
    const enviando = ref(false);

    watch(
        () => props.url,
        async url => {
            mensaje.value = '';
            archivos.value = [];
            const respuesta = url ? await obtener(url) : null;
            incidencia.value = respuesta?.data ?? null;
        },
        { immediate: true },
    );

    const cerrar = (): void => emit('accion', { accion: 'closeModal' });
    const guardar = async (cambio: Promise<{ data: Incidencia } | null>): Promise<void> => {
        enviando.value = true;
        const r = await cambio;
        enviando.value = false;
        if (r) {
            incidencia.value = r.data;
            mensaje.value = '';
            emit('accion', { accion: 'recargar' });
        }
    };
    const responder = async (): Promise<void> => {
        if (archivos.value.length > 0) {
            const subida = await enviarArchivos(`${props.url}/adjuntos`, archivos.value);
            if (!subida) {
                return;
            }
            archivos.value = [];
            incidencia.value = subida.data as Incidencia;
        }
        if (mensaje.value.trim() !== '') {
            await guardar(
                enviarJson(`${props.url}/mensajes`, 'POST', { mensaje: mensaje.value }) as Promise<{
                    data: Incidencia;
                } | null>,
            );
        }
    };
    const cambiarEstado = (estado: string): Promise<void> =>
        guardar(enviarJson(`${props.url}/estado`, 'PUT', { estado }) as Promise<{ data: Incidencia } | null>);
</script>
<template>
    <modal :showModal="url !== null" idModal="modalIncidencia" size="max-w-2xl" @accion="emit('accion', $event)">
        <template v-slot:modalTitle>
            <modalCabecera :titulo="incidencia?.titulo ?? 'Incidencia'" @cerrar="cerrar" />
        </template>
        <template v-slot:modalBody>
            <div v-if="incidencia" class="space-y-4">
                <div class="flex flex-wrap items-center gap-3 text-sm text-gray-500 dark:text-gray-400">
                    <span>{{ String(incidencia.created_at).slice(0, 16) }}</span>
                    <span v-if="incidencia.ocurrencias > 1">· {{ incidencia.ocurrencias }} veces</span>
                    <select
                        v-if="proveedor"
                        :value="incidencia.estado"
                        :class="INPUT"
                        class="ms-auto w-auto!"
                        aria-label="Estado"
                        @change="cambiarEstado(($event.target as HTMLSelectElement).value)">
                        <option v-for="(nombre, estado) in ESTADOS" :key="estado" :value="estado">{{ nombre }}</option>
                    </select>
                    <span v-else class="ms-auto font-medium">
                        {{ ESTADOS[incidencia.estado] ?? incidencia.estado }}
                    </span>
                </div>
                <p
                    class="whitespace-pre-wrap text-sm p-4 rounded-lg bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white">
                    {{ incidencia.detalle }}
                </p>
                <ul
                    v-if="incidencia.adjuntos?.length"
                    class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                    aria-label="Evidencia">
                    <li v-for="a in incidencia.adjuntos" :key="a.id">
                        <a
                            :href="`${url}/adjuntos/${a.id}`"
                            @click.prevent="verPdf(`${url}/adjuntos/${a.id}`, a.nombre)"
                            class="flex h-24 flex-col items-center justify-center gap-1 overflow-hidden rounded-lg border border-gray-200 text-xs text-gray-600 hover:border-brand dark:border-gray-700 dark:text-gray-300">
                            <img
                                v-if="a.mime.startsWith('image/')"
                                :src="`${url}/adjuntos/${a.id}`"
                                :alt="a.nombre"
                                loading="lazy"
                                class="h-full w-full object-cover" />
                            <template v-else>
                                <i class="bi bi-file-earmark-pdf text-2xl" aria-hidden="true"></i>
                                <span class="w-full truncate px-2 text-center">{{ a.nombre }}</span>
                            </template>
                        </a>
                    </li>
                </ul>
                <div
                    v-for="m in incidencia.mensajes"
                    :key="m.id"
                    class="p-4 rounded-lg text-sm"
                    :class="
                        Number(m.del_proveedor)
                            ? 'bg-brand/10 ms-10 text-gray-900 dark:text-white'
                            : 'bg-gray-50 dark:bg-gray-700 me-10 text-gray-900 dark:text-white'
                    ">
                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-1">
                        {{ m.autor }}{{ Number(m.del_proveedor) ? ' (soporte)' : '' }} ·
                        {{ String(m.created_at).slice(0, 16) }}
                    </p>
                    <p class="whitespace-pre-wrap">{{ m.mensaje }}</p>
                </div>
                <div>
                    <label for="incidenciaRespuesta" :class="LABEL">Respuesta</label>
                    <textarea
                        id="incidenciaRespuesta"
                        v-model="mensaje"
                        rows="3"
                        maxlength="5000"
                        :class="INPUT"></textarea>
                </div>
                <evidencia v-model="archivos" />
            </div>
        </template>
        <template v-slot:modalFooter>
            <modalPie
                texto="Responder"
                :ocupado="enviando"
                :deshabilitado="mensaje.trim() === '' && archivos.length === 0"
                @confirmar="responder"
                @cancelar="cerrar" />
        </template>
    </modal>
</template>

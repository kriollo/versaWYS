<script setup lang="ts">
    import { computed, onMounted, ref } from 'vue';

    import customTableSimple from '@/dashboard/js/components/customTableSimple.vue';
    import { BTN_SECONDARY, STAT } from '@/dashboard/js/comun/ui';
    import { enviarJson, obtener } from '@/dashboard/js/comun/useApi';

    // Salud del servicio: cola, incidencias abiertas hace más de un día y las del día por empresa
    const props = defineProps<{ api: string }>();

    interface Monitor {
        cola_pendientes: number;
        cola_fallidos: { id: number; job: string; payload: string; intentos: number; fallo: string }[];
        atascados: { empresa: string; estado: string; pedidos: number; desde: string }[];
        hoy: { empresa: string; pedidos: number; con_error: number }[];
    }
    const datos = ref<Monitor | null>(null);
    const recargar = ref(false);

    const cargar = async (): Promise<void> => {
        const respuesta = await obtener(`${props.api}/monitor`);
        datos.value = respuesta?.data ?? null;
        recargar.value = !recargar.value;
    };
    const reintentar = async (id: number): Promise<void> => {
        if (await enviarJson(`${props.api}/cola/${id}/reintentar`, 'POST', {})) {
            await cargar();
        }
    };

    const filasAtascados = computed(() =>
        (datos.value?.atascados ?? []).map(a => [
            a.empresa,
            'Incidencia abierta +24 h',
            a.pedidos,
            String(a.desde).slice(0, 16),
        ]),
    );
    const filasHoy = computed(() => (datos.value?.hoy ?? []).map(h => [h.empresa, h.pedidos, h.con_error]));
    onMounted(cargar);
</script>
<template>
    <div v-if="datos" class="space-y-6 px-4 pb-6">
        <div class="flex flex-wrap items-stretch gap-4">
            <div :class="STAT" class="min-w-48">
                <p class="text-sm text-gray-500 dark:text-gray-400">Trabajos en cola</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ datos.cola_pendientes }}</p>
            </div>
            <div :class="STAT" class="min-w-48">
                <p class="text-sm text-gray-500 dark:text-gray-400">Trabajos fallidos</p>
                <p
                    class="mt-1 text-2xl font-bold"
                    :class="datos.cola_fallidos.length ? 'text-red-600' : 'text-gray-900 dark:text-white'">
                    {{ datos.cola_fallidos.length }}
                </p>
            </div>
            <button type="button" :class="BTN_SECONDARY" class="self-center" @click="cargar">
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                Actualizar
            </button>
        </div>

        <div v-if="datos.cola_fallidos.length" :class="STAT">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white mb-4">Trabajos fallidos</h3>
            <div
                v-for="t in datos.cola_fallidos"
                :key="t.id"
                class="flex flex-wrap items-center gap-3 py-2 border-b last:border-0 dark:border-gray-700 text-sm">
                <span class="font-medium text-gray-900 dark:text-white">{{ t.job }} #{{ t.id }}</span>
                <span class="font-mono text-xs text-gray-500">{{ t.payload }}</span>
                <span class="text-gray-500">{{ t.fallo }}</span>
                <button type="button" class="ms-auto text-brand hover:underline" @click="reintentar(t.id)">
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    Reintentar
                </button>
            </div>
        </div>

        <div class="grid xl:grid-cols-2 gap-6">
            <customTableSimple
                id="monitorAtascados"
                tablaTitle="Incidencias abiertas +24 h"
                :columns="['Empresa', 'Situación', 'Pedidos', 'Desde']"
                :dataInput="filasAtascados"
                :perPage="10"
                :showPerPage="false"
                :reloadData="recargar" />
            <customTableSimple
                id="monitorHoy"
                tablaTitle="Incidencias de hoy"
                :columns="['Empresa', 'Pedidos', 'Con error']"
                :dataInput="filasHoy"
                :perPage="10"
                :showPerPage="false"
                :reloadData="recargar" />
        </div>
    </div>
</template>

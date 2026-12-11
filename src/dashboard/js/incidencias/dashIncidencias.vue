<script setup lang="ts">
    import { inject, ref } from 'vue';

    import breadcrumb from '@/dashboard/js/components/breadcrumb.vue';
    import lineHr from '@/dashboard/js/components/lineHr.vue';
    import { ICONO_INCIDENCIAS, migas, tabClass } from '@/dashboard/js/comun/ui';
    import incidenciasList from '@/dashboard/js/incidencias/incidenciasList.vue';
    import monitor from '@/dashboard/js/incidencias/monitor.vue';

    // Incidencias de clientes y de la aplicación, y la salud del servicio (solo superadmin)
    const panelUrl = inject<string>('panelUrl', '');
    const api = `/${panelUrl}/incidencias/api`;

    const pestanas = [
        { id: 'incidencias', label: 'Incidencias' },
        { id: 'monitor', label: 'Monitoreo' },
    ] as const;
    const pestana = ref<(typeof pestanas)[number]['id']>('incidencias');
    const breadCrumb = migas(panelUrl, ['Incidencias']);
</script>
<template>
    <div class="w-full flex flex-col">
        <breadcrumb title="Incidencias" :iconSVG="ICONO_INCIDENCIAS" :items="breadCrumb" />
        <div class="relative shadow-md sm:rounded-lg sm:mx-4">
            <lineHr />
            <div class="flex border-b dark:border-gray-700 mb-6 flex-wrap px-4">
                <button
                    v-for="tab in pestanas"
                    :key="tab.id"
                    type="button"
                    :class="tabClass(pestana === tab.id)"
                    @click="pestana = tab.id">
                    {{ tab.label }}
                </button>
            </div>
            <incidenciasList v-if="pestana === 'incidencias'" :api="api" />
            <monitor v-else :api="api" />
        </div>
    </div>
</template>

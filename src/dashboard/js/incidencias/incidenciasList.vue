<script setup lang="ts">
    import { computed, ref } from 'vue';

    import customTable from '@/dashboard/js/components/customTable.vue';
    import { INPUT, pillClass } from '@/dashboard/js/comun/ui';
    import hiloModal from '@/dashboard/js/incidencias/hiloModal.vue';
    import type { AccionData } from '@/dashboard/types/versaTypes';

    // Todas las incidencias, con filtros por estado y origen, y su conversación
    const props = defineProps<{ api: string }>();

    const ESTADOS = [
        ['Abiertas', 'abierta'],
        ['En curso', 'en_curso'],
        ['Resueltas', 'resuelta'],
        ['Todas', ''],
    ] as const;
    const estado = ref<string>('abierta');
    const origen = ref('');
    const refrescar = ref(false);
    const abierta = ref<number | null>(null);
    const filtro = computed(() =>
        [estado.value && `estado=${estado.value}`, origen.value && `origen=${origen.value}`]
            .filter(Boolean)
            .join(' AND '),
    );

    const filtrar = (): void => {
        refrescar.value = !refrescar.value;
    };
    const accion = (data: AccionData): void => {
        if (data.accion === 'ver') {
            abierta.value = Number(data.item.id);
        } else if (data.accion === 'closeModal') {
            abierta.value = null;
        } else if (data.accion === 'recargar') {
            filtrar();
        }
    };
</script>
<template>
    <div>
        <customTable
            id="incidencias"
            key="incidencias"
            tabla-title="Incidencias"
            fieldOrder="updated_at"
            :externalFilters="filtro"
            :refreshData="refrescar"
            :urlData="`${api}/tabla`"
            @accion="accion">
            <template v-slot:buttons>
                <div class="flex justify-between gap-2 px-2">
                    <div class="bg-gray-100 dark:bg-gray-800 p-1 rounded-xl flex items-center">
                        <button
                            v-for="[nombre, valor] in ESTADOS"
                            :key="nombre"
                            type="button"
                            :class="pillClass(estado === valor)"
                            @click="
                                estado = valor;
                                filtrar();
                            ">
                            {{ nombre }}
                        </button>
                    </div>
                    <select v-model="origen" :class="INPUT" class="w-auto!" aria-label="Origen" @change="filtrar">
                        <option value="">Todos los orígenes</option>
                        <option value="cliente">Clientes</option>
                        <option value="app">Aplicación</option>
                    </select>
                </div>
            </template>
        </customTable>
        <hiloModal :url="abierta === null ? null : `${api}/${abierta}`" proveedor @accion="accion" />
    </div>
</template>

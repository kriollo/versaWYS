<script setup lang="ts">
    import { computed, ref } from 'vue';

    import dropZone from '@/dashboard/js/components/dropZone.vue';
    import modal from '@/dashboard/js/components/modal.vue';
    import { getSheetNames, readXlsx } from '@/dashboard/js/composables/useXlsx';
    import modalCabecera from '@/dashboard/js/comun/modalCabecera.vue';
    import { BTN_PRIMARY, BTN_SECONDARY, INPUT, LABEL } from '@/dashboard/js/comun/ui';
    import type { AccionData } from '@/dashboard/types/versaTypes';

    /**
     * Subir una planilla Excel en dos pasos dentro del mismo modal: elegir el archivo y luego la hoja (y si la primera
     * fila trae los títulos). Emite responseUploadExcel con los datos de la hoja, o closeModalUploadExcel.
     */
    const emit = defineEmits(['accion']);
    const props = withDefaults(
        defineProps<{ from?: string; files?: unknown[]; showModal: boolean; returnData?: boolean }>(),
        { from: '', files: () => [], returnData: true },
    );

    interface Elegido {
        archivo: string;
        file: File;
    }
    // Lista propia: la del padre no se vacía y volver a subir el mismo archivo corregido daba «ya existe»
    const archivos = ref<unknown[]>([]);
    const elegido = ref<Elegido | null>(null);
    const hojas = ref<string[]>([]);
    const hoja = ref('');
    const conTitulos = ref(true);
    const leyendo = ref(false);
    const aviso = ref('');
    const listo = computed(() => elegido.value !== null && hoja.value !== '' && !leyendo.value);

    const cerrar = (): void => emit('accion', { accion: 'closeModalUploadExcel', from: props.from });

    const cambiarArchivo = (): void => {
        archivos.value = [];
        elegido.value = null;
        hojas.value = [];
        hoja.value = '';
        aviso.value = '';
    };

    const alElegir = async (d: AccionData): Promise<void> => {
        if (d.accion !== 'addFiles') {
            return;
        }
        const f = d.files as Elegido;
        leyendo.value = true;
        hojas.value = await getSheetNames(f.file);
        leyendo.value = false;
        elegido.value = f;
        hoja.value = hojas.value.length === 1 ? '0' : '';
        aviso.value = '';
    };

    const continuar = async (): Promise<void> => {
        if (!elegido.value || hoja.value === '') {
            return;
        }
        leyendo.value = true;
        const data = props.returnData ? await readXlsx(elegido.value.file, Number(hoja.value)) : [];
        leyendo.value = false;
        if (props.returnData && data.length === 0) {
            aviso.value = `La hoja «${hojas.value[Number(hoja.value)] ?? ''}» no tiene datos. Elige otra hoja.`;
            return;
        }
        emit('accion', {
            accion: 'responseUploadExcel',
            data,
            primeraLinea: conTitulos.value,
            hoja: hoja.value,
            files: elegido.value,
            from: props.from,
        });
        cerrar();
    };
</script>
<template>
    <modal idModal="uploadFile" :showModal="showModal" @accion="cerrar">
        <template #modalTitle>
            <modal-cabecera titulo="Importar desde Excel" @cerrar="cerrar" />
        </template>
        <template #modalBody>
            <div v-if="!elegido" class="space-y-2">
                <p class="text-sm text-gray-700 dark:text-gray-300">Paso 1 de 2: elige la planilla.</p>
                <dropZone
                    :fileTypeValid="['xlsx']"
                    :files="archivos"
                    msgTiposArchivos="Planilla Excel (.xlsx), hasta 10 MB"
                    @accion="alElegir" />
                <p v-if="leyendo" class="text-sm text-gray-600 dark:text-gray-400" role="status">Leyendo el archivo…</p>
            </div>
            <div v-else class="space-y-4">
                <p class="text-sm text-gray-700 dark:text-gray-300">Paso 2 de 2: elige la hoja que quieres importar.</p>
                <div
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800">
                    <span class="flex min-w-0 items-center gap-2 text-sm font-medium text-gray-900 dark:text-white">
                        <i class="bi bi-file-earmark-excel text-xl text-green-600" aria-hidden="true"></i>
                        <span class="wrap-break-word min-w-0">{{ elegido.archivo }}</span>
                    </span>
                    <button type="button" :class="BTN_SECONDARY" @click="cambiarArchivo">Cambiar archivo</button>
                </div>
                <div>
                    <label for="uploadFile-hoja" :class="LABEL">Hoja a importar</label>
                    <select id="uploadFile-hoja" v-model="hoja" :class="INPUT" @change="aviso = ''">
                        <option value="" disabled>Elige la hoja</option>
                        <option v-for="(nombre, i) in hojas" :key="i" :value="String(i)">{{ nombre }}</option>
                    </select>
                </div>
                <label class="flex min-h-11 items-center gap-3 text-sm text-gray-900 dark:text-white">
                    <input
                        v-model="conTitulos"
                        type="checkbox"
                        class="h-5 w-5 rounded text-brand focus:ring-brand/30" />
                    La primera fila tiene los títulos de las columnas
                </label>
                <p
                    v-if="aviso"
                    class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200"
                    role="alert">
                    {{ aviso }}
                </p>
            </div>
        </template>
        <template #modalFooter>
            <button type="button" :class="BTN_SECONDARY" @click="cerrar">Cancelar</button>
            <button v-if="elegido" type="button" :class="BTN_PRIMARY" :disabled="!listo" @click="continuar">
                {{ leyendo ? 'Leyendo…' : 'Continuar' }}
            </button>
        </template>
    </modal>
</template>

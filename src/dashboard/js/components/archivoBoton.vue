<script setup lang="ts">
    import { ref } from 'vue';

    import dropZone from '@/dashboard/js/components/dropZone.vue';
    import modal from '@/dashboard/js/components/modal.vue';
    import modalCabecera from '@/dashboard/js/comun/modalCabecera.vue';
    import modalPie from '@/dashboard/js/comun/modalPie.vue';
    import { BTN_SECONDARY } from '@/dashboard/js/comun/ui';
    import type { AccionData } from '@/dashboard/types/versaTypes';

    /**
     * Subir un archivo en toda la app: un botón que abre un modal con el área para arrastrar o elegir el archivo; al
     * elegirlo se cierra solo y al lado del botón queda su nombre. v-model con el File elegido; @elegido para actuar
     * en el momento (subirlo, ver la vista previa).
     */
    const props = withDefaults(
        defineProps<{
            texto: string;
            titulo?: string;
            ayuda?: string;
            tipos: string[];
            maxMb: number;
            icono?: string;
            idModal: string;
            guardado?: string;
            deshabilitado?: boolean;
            modelValue?: File | null;
            /** Más de uno: se entregan juntos en @elegidos */
            maximo?: number;
        }>(),
        { titulo: '', ayuda: '', icono: 'bi-upload', guardado: '', deshabilitado: false, modelValue: null, maximo: 1 },
    );
    // El v-model va a mano: el compilador del proyecto no admite defineModel
    const emit = defineEmits<{
        elegido: [archivo: File];
        elegidos: [archivos: File[]];
        'update:modelValue': [archivo: File | null];
    }>();

    const abierto = ref(false);
    const descripcion = (): string => `${props.tipos.map(t => `.${t}`).join(', ')} · hasta ${props.maxMb} MB`;
    const alElegir = (data: AccionData): void => {
        if (data.accion !== 'addFiles') {
            return;
        }
        if (props.maximo > 1) {
            emit(
                'elegidos',
                (data.files as { file: File }[]).map(f => f.file),
            );
            abierto.value = false;
            return;
        }
        const elegido = (data.files as { file: File }).file;
        if (elegido) {
            emit('update:modelValue', elegido);
            emit('elegido', elegido);
            abierto.value = false;
        }
    };
</script>
<template>
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" :class="BTN_SECONDARY" :disabled="deshabilitado" @click="abierto = true">
            <i :class="['bi me-2', icono]" aria-hidden="true"></i>
            {{ texto }}
        </button>
        <span v-if="modelValue" class="text-sm text-green-600 dark:text-green-400">
            Seleccionado: {{ modelValue.name }}
        </span>
        <span v-else-if="guardado" class="text-sm text-gray-500 dark:text-gray-400">{{ guardado }}</span>
        <slot />
        <!-- Encima de otro modal (empresa, firmante): z-60 -->
        <modal :showModal="abierto" :idModal="idModal" size="max-w-lg" zIndexClass="z-60" @accion="abierto = false">
            <template v-slot:modalTitle>
                <modalCabecera :titulo="titulo || texto" @cerrar="abierto = false" />
            </template>
            <template v-slot:modalBody>
                <p v-if="ayuda" class="mb-3 text-sm text-gray-600 dark:text-gray-300">{{ ayuda }}</p>
                <dropZone
                    :fileTypeValid="tipos"
                    :msgTiposArchivos="descripcion()"
                    :maxSizeFileMB="maxMb"
                    :multiple="maximo > 1"
                    :nfilesMultiple="maximo"
                    @accion="alElegir" />
            </template>
            <template v-slot:modalFooter>
                <modalPie texto="Listo" @confirmar="abierto = false" @cancelar="abierto = false" />
            </template>
        </modal>
    </div>
</template>

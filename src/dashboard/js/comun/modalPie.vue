<script setup lang="ts">
    import { BTN_MODAL_CANCEL, BTN_MODAL_OK } from '@/dashboard/js/comun/ui';

    // El pie de un modal: confirmar y cancelar (como en empresaForm)
    withDefaults(defineProps<{ texto?: string; ocupado?: boolean; deshabilitado?: boolean }>(), {
        texto: 'Guardar',
        ocupado: false,
        deshabilitado: false,
    });
    const emit = defineEmits<{ confirmar: []; cancelar: [] }>();
</script>
<template>
    <div class="flex justify-end gap-2">
        <button type="button" :class="BTN_MODAL_OK" :disabled="ocupado || deshabilitado" @click="emit('confirmar')">
            {{ ocupado ? 'Procesando...' : texto }}
        </button>
        <button type="button" :class="BTN_MODAL_CANCEL" @click="emit('cancelar')">Cancelar</button>
    </div>
</template>

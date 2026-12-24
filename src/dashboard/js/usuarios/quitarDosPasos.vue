<script setup lang="ts">
    import Swal from '@/dashboard/js/comun/swal';
    import { enviarJson } from '@/dashboard/js/comun/useApi';
    import { getPanelUrl, versaAlert } from '@/dashboard/js/functions';

    // Para quien perdió el teléfono con su app de códigos: va en la ventana donde el administrador cambia la contraseña
    const props = defineProps<{ tokenId: string }>();

    const quitar = async (): Promise<void> => {
        const { isConfirmed } = await Swal.fire({
            title: '¿Quitar la verificación en dos pasos?',
            text: 'El usuario entrará solo con su contraseña hasta que la active de nuevo. Confirma antes que es quien dice ser.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Quitar',
            cancelButtonText: 'Cancelar',
        });
        if (!isConfirmed) {
            return;
        }
        const r = await enviarJson(`/${getPanelUrl()}/dos-pasos/api/quitar-usuario`, 'POST', {
            tokenid: props.tokenId,
            csrf_token: document.querySelector<HTMLInputElement>('input[name="_csrf_token"]')?.value ?? '',
        });
        if (r) {
            versaAlert({ title: 'Verificación en dos pasos', message: r.message, type: 'success' });
        }
    };
</script>
<template>
    <button type="button" class="mt-4 py-1.5 text-sm text-red-600 dark:text-red-400 hover:underline" @click="quitar">
        ¿Perdió su teléfono? Quitar la verificación en dos pasos
    </button>
</template>

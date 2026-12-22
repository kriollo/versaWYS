<script setup lang="ts">
    // El título de un modal con su botón de cerrar (como en empresaForm)
    defineProps<{ titulo: string }>();
    const emit = defineEmits<{ cerrar: [] }>();
</script>
<template>
    <div class="flex justify-between gap-2">
        <h3 class="min-w-0 wrap-break-word text-lg font-medium text-gray-900 dark:text-white">{{ titulo }}</h3>
        <button
            type="button"
            aria-label="Cerrar"
            class="text-gray-400 bg-transparent hover:bg-gray-200 hover:text-gray-900 rounded-lg text-sm w-8 h-8 ms-auto inline-flex justify-center items-center dark:hover:bg-gray-600 dark:hover:text-white"
            @click="emit('cerrar')">
            <svg aria-hidden="true" class="w-3 h-3" fill="none" viewBox="0 0 14 14" xmlns="http://www.w3.org/2000/svg">
                <path
                    d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6"
                    stroke="currentColor"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2" />
            </svg>
        </button>
    </div>
</template>

<script setup lang="ts">
    import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

    import archivoBoton from '@/dashboard/js/components/archivoBoton.vue';

    // Archivos de evidencia por enviar: se eligen, se arrastran o se pegan (Ctrl + V de una captura)
    const props = defineProps<{ modelValue: File[] }>();
    const emit = defineEmits<{ 'update:modelValue': [archivos: File[]] }>();
    const MAX_BYTES = 5 * 1024 * 1024;
    const TIPOS = new Set(['image/png', 'image/jpeg', 'image/webp', 'application/pdf']);
    const aviso = ref('');

    const agregar = (lista: Iterable<File>): void => {
        const nuevos = [...lista];
        const validos = nuevos.filter(f => TIPOS.has(f.type) && f.size <= MAX_BYTES);
        aviso.value = validos.length < nuevos.length ? 'Solo imágenes PNG, JPG o WebP y PDF de hasta 5 MB.' : '';
        emit('update:modelValue', [...props.modelValue, ...validos].slice(0, 10));
    };
    const pegar = (e: ClipboardEvent): void => {
        const imagenes = [...(e.clipboardData?.files ?? [])];
        if (imagenes.length > 0) {
            e.preventDefault();
            agregar(imagenes);
        }
    };
    const quitar = (i: number): void => {
        emit(
            'update:modelValue',
            props.modelValue.filter((_, n) => n !== i),
        );
    };
    const peso = computed(() => props.modelValue.map(f => `${Math.max(1, Math.round(f.size / 1024))} KB`));

    onMounted(() => document.addEventListener('paste', pegar));
    onBeforeUnmount(() => document.removeEventListener('paste', pegar));
</script>
<template>
    <div>
        <archivoBoton
            idModal="modalEvidencia"
            texto="Adjuntar capturas o PDF"
            titulo="Adjuntar evidencia"
            ayuda="También puedes pegar una captura con Ctrl + V."
            icono="bi-paperclip"
            :tipos="['png', 'jpg', 'jpeg', 'webp', 'pdf']"
            :maxMb="5"
            :maximo="10"
            @elegidos="agregar" />
        <p v-if="aviso" role="alert" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ aviso }}</p>
        <ul v-if="modelValue.length > 0" class="mt-2 space-y-1">
            <li
                v-for="(f, i) in modelValue"
                :key="`${f.name}${i}`"
                class="flex items-center justify-between gap-2 rounded-lg bg-gray-50 px-3 py-1.5 text-sm text-gray-900 dark:bg-gray-800 dark:text-gray-100">
                <span class="min-w-0 truncate">{{ f.name }}</span>
                <span class="flex shrink-0 items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                    {{ peso[i] }}
                    <button
                        type="button"
                        class="p-1.5 text-red-600 dark:text-red-400"
                        :aria-label="`Quitar ${f.name}`"
                        @click="quitar(i)">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </span>
            </li>
        </ul>
    </div>
</template>

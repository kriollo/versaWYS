import Swal from '@/dashboard/js/comun/swal';
import { inject, ref, type Ref } from 'vue';

import { API_RESPONSE_CODES } from '@/dashboard/js/constants';
import { getPanelUrl, versaFetch } from '@/dashboard/js/functions';
import type { VersaFetchResponse } from '@/dashboard/types/versaTypes.d';

interface ExportPrepareResult {
    token: string;
    filename: string;
    size_bytes: number;
}

export interface QueryResult {
    // Error: la base rechazó la consulta (el mensaje viene en message)
    type: 'rows' | 'ack' | 'error';
    columns: string[];
    rows: Record<string, unknown>[];
    total: number;
    truncated: boolean;
    message?: string;
}

export function useDatabaseBackup(): {
    exporting: Ref<boolean>;
    importing: Ref<boolean>;
    running: Ref<boolean>;
    exportDatabase: () => Promise<{ success: boolean; message?: string }>;
    importDatabase: (file: File) => Promise<{ success: boolean; message?: string }>;
    runQuery: (query: string) => Promise<{ success: boolean; message?: string; data?: QueryResult }>;
} {
    const panelUrl = inject<string>('panelUrl', '') || getPanelUrl(),
        csrfToken = inject<Ref<string>>('csrf_token', ref('')),
        apiBase = `/${panelUrl}/configuracion/database`,
        exporting = ref(false),
        importing = ref(false),
        running = ref(false);

    /**
     * Exportar, importar y la consola SQL piden la contraseña otra vez (vale 10 minutos): si el servidor responde
     * `requiere_clave`, se pide y se reintenta con ella.
     */
    async function conClave(
        enviar: (clave: string | null) => Promise<VersaFetchResponse>,
        clave: string | null = null,
    ): Promise<VersaFetchResponse> {
        const res = await enviar(clave);
        if ((res as VersaFetchResponse & { requiere_clave?: boolean }).requiere_clave !== true) {
            return res;
        }

        const { value } = await Swal.fire({
            title: 'Confirma tu contraseña',
            text: res.message,
            input: 'password',
            inputAttributes: { autocomplete: 'current-password' },
            showCancelButton: true,
            confirmButtonText: 'Continuar',
            cancelButtonText: 'Cancelar',
        });
        if (typeof value !== 'string' || value === '') {
            return { success: 0, message: 'Operación cancelada: falta confirmar la contraseña' };
        }

        return conClave(enviar, value);
    }

    async function exportDatabase(): Promise<{ success: boolean; message?: string }> {
        exporting.value = true;
        try {
            const res = await conClave(clave =>
                versaFetch({
                    url: `${apiBase}/export/prepare`,
                    method: 'POST',
                    data: { csrf_token: csrfToken.value, ...(clave ? { clave_actual: clave } : {}) },
                }),
            );

            if (res.success !== API_RESPONSE_CODES.SUCCESS) {
                return { success: false, message: (res as unknown as { message?: string }).message };
            }

            const data = res.data as ExportPrepareResult;
            window.open(`${apiBase}/export/${data.token}/download`, '_blank');

            return { success: true };
        } finally {
            exporting.value = false;
        }
    }

    async function importDatabase(file: File): Promise<{ success: boolean; message?: string }> {
        importing.value = true;
        try {
            const res = await conClave(clave => {
                const formData = new FormData();
                formData.append('dump', file);
                formData.append('csrf_token', csrfToken.value);
                if (clave) {
                    formData.append('clave_actual', clave);
                }

                return versaFetch({ url: `${apiBase}/import`, method: 'POST', data: formData });
            });

            return {
                success: res.success === API_RESPONSE_CODES.SUCCESS,
                message: (res as unknown as { message?: string }).message,
            };
        } finally {
            importing.value = false;
        }
    }

    async function runQuery(query: string): Promise<{ success: boolean; message?: string; data?: QueryResult }> {
        running.value = true;
        try {
            const res = await conClave(clave =>
                versaFetch({
                    url: `${apiBase}/query`,
                    method: 'POST',
                    data: { query, csrf_token: csrfToken.value, ...(clave ? { clave_actual: clave } : {}) },
                }),
            );

            return {
                success: res.success === API_RESPONSE_CODES.SUCCESS,
                message: (res as unknown as { message?: string }).message,
                data: res.data as QueryResult | undefined,
            };
        } finally {
            running.value = false;
        }
    }

    return { exporting, importing, running, exportDatabase, importDatabase, runQuery };
}

export default useDatabaseBackup;

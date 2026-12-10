import { createApp, h, provide, ref, type Ref } from 'vue';

import { getCsrfTokenRef, initCsrfToken } from '@/dashboard/js/composables/csrfStore';
import { $dom } from '@/dashboard/js/composables/dom';
import { GLOBAL_CONSTANTS } from '@/dashboard/js/constants';
import { getPanelUrl, isValidModuleName, sanitizeModulePath } from '@/dashboard/js/functions';
import { handleError, handleHMRError } from '@/dashboard/js/vueLoader/devUtils';

interface PublicProvider {
    debug: typeof debug;
    csrf_token: Ref<string>;
    current_user: Record<string, unknown>;
    panelUrl: string;
    empresaSelected: string;
    menu_user: Record<string, unknown>;
    ws_url: string;
}

interface VueHostElement extends HTMLElement {
    __vue_app__?: { unmount: () => void };
}

const debug = ref(Boolean($dom('#debug'))); // Default to false if the element is not found

const loadModule = async (): Promise<void> => {
    const $contenedor = $dom('#main-content') as VueHostElement;
    const $csrfToken = $dom('#csrf_token') as HTMLInputElement;
    const $current_user = $dom('#current_user') as HTMLInputElement;
    const $empresaSelected = $dom('#selectEmpresa') as HTMLSelectElement;
    const $menu = $dom('#menu_user') as HTMLInputElement;
    const $ws_url = $dom('#ws_url') as HTMLInputElement;

    // Inicializar el store reactivo con el valor del DOM y obtener la referencia compartida
    initCsrfToken($csrfToken?.value ?? '');
    const csrfTokenRef = getCsrfTokenRef();

    const url = new URL(import.meta.url);
    const urlParams = url.search;
    const searchParams = new URLSearchParams(urlParams);
    const module = searchParams.get('m');
    let validatedModule = 'unknown';
    try {
        const public_provider: PublicProvider = {
            debug,
            csrf_token: csrfTokenRef,
            current_user: JSON.parse($current_user?.value ?? '{}') || {},
            panelUrl: getPanelUrl(),
            empresaSelected: $empresaSelected ? $empresaSelected.value : '',
            menu_user: $menu ? JSON.parse($menu.value) : [],
            ws_url: $ws_url ? $ws_url.value.replaceAll(/^"|"$/g, '') : '',
        };

        if (!$contenedor) {
            throw new Error('No se encontró el contenedor para montar la aplicación Vue.');
        }
        if (!module || '' === module.trim() || 'undefined' === module || 'null' === module) {
            throw new Error('No se ha especificado un módulo para cargar.');
        }
        validatedModule = module;
        validatedModule = sanitizeModulePath(validatedModule);
        validatedModule = validatedModule.startsWith('/')
            ? validatedModule.slice(GLOBAL_CONSTANTS.ONE)
            : validatedModule;
        // Validar el parámetro del módulo
        if (!isValidModuleName(validatedModule)) {
            throw new Error('El parámetro del módulo contiene caracteres no permitidos.');
        }

        const component = validatedModule.split('/').pop() as string;
        if (!component) {
            throw new Error('No se ha especificado un componente para cargar.');
        } // Importar dinámicamente el módulo
        const moduleResponse = await import(
            `@/${validatedModule}.js?v=${(window as any).AppConfig?.version ?? Date.now()}`
        );
        // Se navegó a otra página mientras se descargaba: montarlo taparía la página actual
        const vigente = (window as any).__spaVueVigente as string | undefined;
        if (vigente !== undefined && vigente !== import.meta.url) {
            return;
        }
        if (moduleResponse) {
            // Evita advertencia de Vue al remount en navegación SPA del mismo host.
            $contenedor.__vue_app__?.unmount();

            // Montar el módulo en el contenedor
            // Fuera de setup(): render() también lo usa
            const componentKey = ref(Date.now());
            const app = createApp({
                components: { [component]: moduleResponse.default },
                setup(): unknown {
                    // Configuración de la aplicación según el modo de depuración
                    if (debug.value) {
                        console.log('Debug mode is enabled');
                    }
                    for (const key in public_provider) {
                        if (Object.hasOwn(public_provider, key)) {
                            provide(key, public_provider[key as keyof PublicProvider]);
                        }
                    }

                    return {
                        componentKey,
                    };
                },
                name: 'App',
                // Sin template en texto: Vue no compila en el navegador y la CSP no necesita 'unsafe-eval'
                render: () => h(moduleResponse.default, { key: componentKey.value }),
            });

            // Configuración de la aplicación según el modo de depuración
            if (debug.value) {
                app.config.warnHandler = function warnHandler(msg, vm, trace): void {
                    // Console.warn(msg, vm, trace);
                    handleHMRError(msg, trace);
                };
                app.config.errorHandler = function errorHandler(err, vm, info): void {
                    // También a la consola: las pruebas en navegador detectan el error por ahí
                    console.error('[Vue]', err);
                    handleHMRError(err instanceof Error ? err.stack || 'Unknown stack' : 'Unknown error', info);
                };
                app.config.compilerOptions.comments = true;
            } else {
                app.config.compilerOptions.comments = false;
            }
            app.config.performance = true;
            app.config.compilerOptions.whitespace = 'condense';

            // Mount() vacía el contenedor: el token CSRF que versaFetch lee del DOM tiene que quedar fuera
            if ($csrfToken && $contenedor.contains($csrfToken)) {
                $contenedor.before($csrfToken);
            }

            if (localStorage.getItem('spa_debug') === 'true' || (window as any).AppConfig?.debug === true) {
                console.log(`[SPA] Link: ${window.location.href} | Página: ${validatedModule}`);
            }
            app.mount($contenedor, true);
        }
    } catch (error) {
        handleError(error, validatedModule, $contenedor);
    }
};

await loadModule();

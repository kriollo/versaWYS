import { type App, type Component, createApp, h } from 'vue';

import LauncherMenu from '@/dashboard/js/dashboard/LauncherMenu.vue';
import { getPanelUrl } from '@/dashboard/js/functions';
import campana from '@/dashboard/js/notificaciones/campana.vue';

/*
 * Lo que vive en la barra superior: la campana de notificaciones y el buscador de opciones del menú (Ctrl + K). El SPA
 * reemplaza #content-general (y con él la barra) al navegar a páginas HTML: se vuelven a montar en la barra nueva.
 * El estado vive en window y no en el módulo: el SPA vuelve a cargar este script con otro ?v= en cada página, cada carga
 * es un módulo nuevo, y con variables del módulo cada copia dejaría su app montada (consultando o escuchando) para siempre.
 */
interface Montada {
    app: App | null;
    en: Element | null;
}
interface EstadoBarra {
    campana: Montada;
    launcher: Montada;
    escuchando: boolean;
}
const global = window as unknown as { __barraSuperior?: EstadoBarra };
global.__barraSuperior ??= { campana: { app: null, en: null }, launcher: { app: null, en: null }, escuchando: false };
const estado = global.__barraSuperior;

const montarEn = (montada: Montada, selector: string, crear: (contenedor: Element) => App): void => {
    const contenedor = document.querySelector(selector);
    if (!contenedor || contenedor === montada.en) {
        return;
    }
    montada.app?.unmount();
    montada.app = crear(contenedor);
    montada.app.mount(contenedor);
    montada.en = contenedor;
};

const menuDe = (contenedor: Element): unknown[] => {
    try {
        const menu = JSON.parse(contenedor.getAttribute('data-menu') ?? '[]');
        return Array.isArray(menu) ? menu : [];
    } catch {
        return [];
    }
};

const montar = (): void => {
    montarEn(estado.campana, '#campanaNotificaciones', () => createApp({ render: () => h(campana as Component) }));
    montarEn(estado.launcher, '#launcherNav', contenedor =>
        createApp({ render: () => h(LauncherMenu as Component) })
            .provide('menu_user', menuDe(contenedor))
            .provide('panelUrl', getPanelUrl()),
    );
};

montar();
if (!estado.escuchando) {
    estado.escuchando = true;
    document.addEventListener('spa:finish', montar);
}

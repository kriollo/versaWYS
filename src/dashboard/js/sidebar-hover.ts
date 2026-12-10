/**
 * Manejador de hover inteligente para submenús del sidebar
 * Mejora la experiencia de usuario al navegar entre menús y submenús
 */

let currentOpenDropdown: HTMLElement | null = null;
let _currentParentItem: HTMLElement | null = null;
let hoverTimeout: number | null = null;
let showTimeout: number | null = null;

const HOVER_DELAY = 250; // Ms de delay antes de ocultar
const SHOW_DELAY = 150; // Ms de delay antes de mostrar
const DROPDOWN_MARGIN = 8; // Separación mínima con los bordes de la ventana
// Se guardan las secciones expandidas: por defecto todas vienen contraídas.
const SECTION_STORAGE_KEY = 'versaWYS.sidebar.expandedSections';
let lastSectionUrl = '';

/** En teléfono y tablet vertical el submenú es un acordeón que se abre al tocar, no un panel flotante. */
const esMovil = (): boolean => window.innerWidth < 1024;

/**
 * Ajusta un submenú para que siempre quepa en la ventana.
 *
 * Los submenús se abren a la derecha del ítem padre y, cuando el menú tiene muchas
 * opciones, se salían por abajo de la pantalla. Acá se pasan a `position: fixed`,
 * se limita su alto, se les da scroll interno y se los desplaza para que no queden
 * opciones inalcanzables. Al ser `fixed` no los recorta el scroll del sidebar.
 */
function fitDropdownToViewport(dropdown: HTMLElement, parentItem: HTMLElement): void {
    if (esMovil()) {
        return;
    }
    // Si el submenú no está desplegado (display:none) no hay nada que medir
    if (getComputedStyle(dropdown).display === 'none') {
        return;
    }

    const parentRect = parentItem.getBoundingClientRect();
    const nav = document.querySelector('nav');
    const navBottom = nav ? nav.getBoundingClientRect().bottom : 0;
    const topLimit = Math.max(DROPDOWN_MARGIN, navBottom + DROPDOWN_MARGIN);
    const bottomLimit = window.innerHeight - DROPDOWN_MARGIN;
    const maxAvailable = Math.max(1, bottomLimit - topLimit);

    // Medir el alto natural sin el límite anterior (el submenú está visible por el hover)
    dropdown.style.maxHeight = 'none';
    // ScrollHeight no incluye los bordes: con box-sizing border-box, limitar el alto a scrollHeight deja la caja
    // 2px más baja que su contenido y aparece el scroll aunque haya pocas opciones
    const naturalHeight = dropdown.scrollHeight + dropdown.offsetHeight - dropdown.clientHeight;
    const height = Math.min(naturalHeight, maxAvailable);
    const { width } = dropdown.getBoundingClientRect();

    // Mantener el submenú alineado con el ítem padre, salvo que se salga por arriba o abajo
    let top = Math.max(topLimit, parentRect.top);
    if (top + height > bottomLimit) {
        top = bottomLimit - height;
    }
    top = Math.max(topLimit, top);

    // Que tampoco se salga por la derecha en pantallas angostas
    let left = parentRect.right + DROPDOWN_MARGIN;
    if (left + width > window.innerWidth - DROPDOWN_MARGIN) {
        left = window.innerWidth - DROPDOWN_MARGIN - width;
    }
    left = Math.max(DROPDOWN_MARGIN, left);

    dropdown.style.position = 'fixed';
    dropdown.style.maxHeight = `${height}px`;
    // Scroll solo si de verdad no cabe en la ventana
    dropdown.style.overflowY = naturalHeight > maxAvailable ? 'auto' : 'hidden';
    dropdown.style.overscrollBehavior = 'contain';
    dropdown.style.top = `${top}px`;
    dropdown.style.left = `${left}px`;
}

/**
 * Oculta todos los dropdowns abiertos inmediatamente
 */
function hideAllDropdowns(): void {
    const allDropdowns = document.querySelectorAll<HTMLElement>('ul[id^="dropdown-"]');
    allDropdowns.forEach(dropdown => {
        dropdown.style.visibility = 'hidden';
        dropdown.style.opacity = '0';
        dropdown.style.pointerEvents = 'none';
    });

    document.querySelectorAll('.sidebar-item-button[aria-expanded="true"]').forEach(b => {
        b.setAttribute('aria-expanded', 'false');
    });

    // Ocultar todos los tooltips también
    const allTooltips = document.querySelectorAll<HTMLElement>('.tooltip-sidebar');
    allTooltips.forEach(tooltip => {
        tooltip.style.visibility = 'hidden';
        tooltip.style.opacity = '0';
    });

    currentOpenDropdown = null;
    _currentParentItem = null;
}

/**
 * Lee las secciones colapsadas guardadas en el navegador.
 */
function readCollapsedSections(): Set<string> {
    try {
        const raw = localStorage.getItem(SECTION_STORAGE_KEY);
        const parsed: unknown = raw ? JSON.parse(raw) : [];
        if (!Array.isArray(parsed)) {
            return new Set();
        }

        return new Set(parsed.filter((value): value is string => typeof value === 'string'));
    } catch {
        return new Set();
    }
}

/**
 * Guarda las secciones colapsadas. Si localStorage no está disponible, el colapso sigue
 * funcionando durante la sesión actual.
 */
function writeCollapsedSections(collapsed: Set<string>): void {
    try {
        localStorage.setItem(SECTION_STORAGE_KEY, JSON.stringify([...collapsed]));
    } catch {
        // Sin persistencia: no es un error para la UI.
    }
}

/**
 * Devuelve los ítems del menú que pertenecen a una sección.
 */
function sectionItems(sectionKey: string): HTMLElement[] {
    return [...document.querySelectorAll<HTMLElement>('[data-sidebar-section]')].filter(
        item => item.dataset.sidebarSection === sectionKey,
    );
}

/**
 * Indica si el sidebar está contraído (sólo iconos). En ese modo los encabezados de
 * sección se ocultan por CSS, así que las secciones no pueden expandirse a mano:
 * todos los ítems deben quedar visibles para no dejar el menú vacío.
 */
function isSidebarCollapsed(): boolean {
    return document.querySelector('#sidebar')?.classList.contains('w-16') ?? false;
}

/**
 * Aplica el estado colapsado/expandido de una sección.
 */
function setSectionCollapsed(
    sectionKey: string,
    collapsed: boolean,
    options: { toggle: HTMLElement | null; persist: boolean },
): void {
    const { toggle, persist } = options;
    const hideItems = collapsed && !isSidebarCollapsed();
    sectionItems(sectionKey).forEach(item => {
        item.style.display = hideItems ? 'none' : '';
    });

    if (toggle) {
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        toggle.querySelector<HTMLElement>('[data-section-caret]')?.classList.toggle('-rotate-90', collapsed);
    }

    if (collapsed && currentOpenDropdown && _currentParentItem?.dataset.sidebarSection === sectionKey) {
        hideAllDropdowns();
    }

    if (!persist) {
        return;
    }

    const expandedSections = readCollapsedSections();
    if (collapsed) {
        expandedSections.delete(sectionKey);
    } else {
        expandedSections.add(sectionKey);
    }
    writeCollapsedSections(expandedSections);
}

/**
 * Detecta las secciones que contienen la página actual comparando la URL con los enlaces del
 * menú. No depende de las clases activas: `dashboard.ts` las actualiza después de la navegación
 * SPA y, en ese instante, el ítem anterior todavía puede estar marcado.
 */
function activeSectionKeys(): Set<string> {
    const keys = new Set<string>();
    const currentPath = window.location.pathname.replace(/\/+$/, '') || '/';

    document.querySelectorAll<HTMLElement>('[data-sidebar-section]').forEach(item => {
        const key = item.dataset.sidebarSection ?? '';
        if (key === '') {
            return;
        }

        const hasActiveLink = [...item.querySelectorAll<HTMLAnchorElement>('a[href]')].some(link => {
            const href = link.getAttribute('href') ?? '';
            if (!href.startsWith('/')) {
                return false;
            }

            const linkPath = (href.split('?')[0] ?? '').replace(/\/+$/, '') || '/';
            return currentPath === linkPath || currentPath.startsWith(`${linkPath}/`);
        });

        if (hasActiveLink) {
            keys.add(key);
        }
    });

    return keys;
}

/**
 * Re-aplica el estado guardado de todas las secciones. Se usa al contraer/expandir el
 * sidebar: contraído muestra todos los ítems (aunque su sección esté colapsada) y
 * expandido vuelve al estado que el usuario dejó en cada sección.
 */
function syncSectionsWithSidebar(): void {
    const toggles = [...document.querySelectorAll<HTMLElement>('[data-section-toggle]')];
    const expandedSections = readCollapsedSections();
    toggles.forEach(toggle => {
        const sectionKey = toggle.dataset.sectionToggle ?? '';
        if (sectionKey === '') {
            return;
        }

        setSectionCollapsed(sectionKey, !expandedSections.has(sectionKey), { toggle, persist: false });
    });
}

/**
 * Observa la clase del sidebar para re-aplicar las secciones cuando cambia entre
 * contraído (`w-16`) y expandido (`w-56`).
 */
function observeSidebarCollapse(): void {
    const sidebar = document.querySelector('#sidebar');
    if (!sidebar || !(sidebar instanceof HTMLElement) || sidebar.dataset.collapseObserved === '1') {
        return;
    }
    sidebar.dataset.collapseObserved = '1';

    let wasCollapsed = sidebar.classList.contains('w-16');
    new MutationObserver(() => {
        const collapsed = sidebar.classList.contains('w-16');
        if (collapsed === wasCollapsed) {
            return;
        }
        wasCollapsed = collapsed;
        syncSectionsWithSidebar();
    }).observe(sidebar, { attributes: true, attributeFilter: ['class'] });
}

/**
 * Inicializa el colapso/expansión de las secciones del sidebar que tienen más de un menú.
 * El estado se guarda en localStorage y se expande la sección activa al navegar.
 */
function initSidebarSections(): void {
    const toggles = [...document.querySelectorAll<HTMLElement>('[data-section-toggle]')];
    observeSidebarCollapse();
    if (toggles.length === 0) {
        return;
    }

    const expandedSections = readCollapsedSections();
    toggles.forEach(toggle => {
        const sectionKey = toggle.dataset.sectionToggle ?? '';
        if (sectionKey === '') {
            return;
        }

        setSectionCollapsed(sectionKey, !expandedSections.has(sectionKey), { toggle, persist: false });

        if (toggle.dataset.sectionBound !== '1') {
            toggle.dataset.sectionBound = '1';
            toggle.addEventListener('click', () => {
                const isCollapsed = toggle.getAttribute('aria-expanded') === 'false';
                setSectionCollapsed(sectionKey, !isCollapsed, { toggle, persist: true });
            });
        }
    });

    // Al cambiar de página, la sección que contiene el ítem activo se expande para que se vea.
    const currentUrl = window.location.pathname + window.location.search;
    if (currentUrl === lastSectionUrl) {
        return;
    }
    lastSectionUrl = currentUrl;

    const activeKeys = activeSectionKeys();
    toggles.forEach(toggle => {
        const sectionKey = toggle.dataset.sectionToggle ?? '';
        if (activeKeys.has(sectionKey) && toggle.getAttribute('aria-expanded') === 'false') {
            setSectionCollapsed(sectionKey, false, { toggle, persist: true });
        }
    });
}

/**
 * Muestra un submenú con delay
 */
function showDropdown(dropdown: HTMLElement, parentItem: HTMLElement): void {
    // Cancelar cualquier timeout pendiente
    if (hoverTimeout) {
        clearTimeout(hoverTimeout);
        hoverTimeout = null;
    }

    if (showTimeout) {
        clearTimeout(showTimeout);
        showTimeout = null;
    }

    // Si ya hay un dropdown abierto diferente, cerrarlo inmediatamente
    if (currentOpenDropdown && currentOpenDropdown !== dropdown) {
        hideAllDropdowns();
    }

    // Ocultar el tooltip del item padre cuando se muestra el dropdown
    const tooltip = parentItem.querySelector<HTMLElement>('.tooltip-sidebar');
    if (tooltip) {
        tooltip.style.visibility = 'hidden';
        tooltip.style.opacity = '0';
    }

    showTimeout = window.setTimeout(() => {
        fitDropdownToViewport(dropdown, parentItem);
        dropdown.style.visibility = 'visible';
        dropdown.style.opacity = '1';
        dropdown.style.pointerEvents = 'auto';
        currentOpenDropdown = dropdown;
        _currentParentItem = parentItem;
        showTimeout = null;
    }, SHOW_DELAY);
}

/**
 * Oculta un submenú con delay
 */
function hideDropdown(dropdown: HTMLElement, parentItem?: HTMLElement): void {
    dropdown.style.visibility = 'hidden';
    dropdown.style.opacity = '0';
    dropdown.style.pointerEvents = 'none';

    if (currentOpenDropdown === dropdown) {
        currentOpenDropdown = null;
        _currentParentItem = null;
    } // Restaurar el tooltip si existe
    if (parentItem) {
        const tooltip = parentItem.querySelector<HTMLElement>('.tooltip-sidebar');
        if (tooltip && document.querySelector('#sidebar')?.classList.contains('w-16')) {
            tooltip.style.visibility = 'visible';
            tooltip.style.opacity = '1';
        }
    }
}

/**
 * Programa el ocultado de un submenú
 */
function scheduleHideDropdown(dropdown: HTMLElement, parentItem?: HTMLElement): void {
    if (showTimeout) {
        clearTimeout(showTimeout);
        showTimeout = null;
    }

    if (hoverTimeout) {
        clearTimeout(hoverTimeout);
    }

    hoverTimeout = window.setTimeout(() => {
        hideDropdown(dropdown, parentItem);
        hoverTimeout = null;
    }, HOVER_DELAY);
}

/**
 * Cancela el ocultado programado
 */
function cancelHideDropdown(): void {
    if (hoverTimeout) {
        clearTimeout(hoverTimeout);
        hoverTimeout = null;
    }

    if (showTimeout) {
        clearTimeout(showTimeout);
        showTimeout = null;
    }
}

/**
 * Inicializa los event listeners para los menús
 */
function initSidebarDropdowns(): void {
    const sidebarItems = document.querySelectorAll<HTMLElement>('.sidebar-item');

    // Primero ocultar todos los dropdowns
    hideAllDropdowns();

    // Si el sidebar tiene scroll, cerrar el submenú abierto para que no quede flotando
    const sidebarScroll = document.querySelector<HTMLElement>('.sidebar-scroll');
    if (sidebarScroll && sidebarScroll.dataset.scrollBound !== '1') {
        sidebarScroll.dataset.scrollBound = '1';
        sidebarScroll.addEventListener(
            'scroll',
            () => {
                if (currentOpenDropdown && !esMovil()) {
                    hideAllDropdowns();
                }
            },
            { passive: true },
        );
    }

    sidebarItems.forEach(item => {
        const dropdown = item.querySelector<HTMLElement>('ul[id^="dropdown-"]');

        if (!dropdown) {
            return;
        }

        // Eventos del item del menú padre
        item.addEventListener('mouseenter', () => {
            if (esMovil()) {
                return;
            }
            cancelHideDropdown();
            showDropdown(dropdown, item);
        });

        item.addEventListener('mouseleave', event => {
            if (esMovil()) {
                return;
            }
            // Solo programar ocultado si no nos movemos al submenú
            const mouseEvent = event as MouseEvent;
            const relatedTarget = mouseEvent.relatedTarget as HTMLElement;
            if (!dropdown.contains(relatedTarget)) {
                scheduleHideDropdown(dropdown, item);
            }
        });

        // Eventos del submenú
        dropdown.addEventListener('mouseenter', () => {
            cancelHideDropdown();
        });

        dropdown.addEventListener('mouseleave', () => {
            if (!esMovil()) {
                scheduleHideDropdown(dropdown, item);
            }
        });

        // Al tocar o con el teclado: abre y cierra. Una sola vez por botón, aunque la navegación SPA reinicialice
        const boton = item.querySelector<HTMLElement>('.sidebar-item-button');
        if (boton && boton.dataset.acordeon !== '1') {
            boton.dataset.acordeon = '1';
            boton.setAttribute('aria-expanded', 'false');
            boton.addEventListener('click', () => {
                // Escritorio: el clic (o Enter con el teclado) abre el flyout; el hover lo sigue manejando el mouse
                if (!esMovil()) {
                    cancelHideDropdown();
                    showDropdown(dropdown, item);
                    boton.setAttribute('aria-expanded', 'true');
                    return;
                }
                const abrir = dropdown.style.visibility !== 'visible';
                hideAllDropdowns();
                if (abrir) {
                    dropdown.removeAttribute('style');
                    dropdown.style.visibility = 'visible';
                    dropdown.style.opacity = '1';
                    dropdown.style.pointerEvents = 'auto';
                    currentOpenDropdown = dropdown;
                    _currentParentItem = item;
                    boton.setAttribute('aria-expanded', 'true');
                    boton.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        // Con el teclado: si el foco sale del ítem y de su submenú, se cierra (escritorio)
        if (item.dataset.focoFuera !== '1') {
            item.dataset.focoFuera = '1';
            item.addEventListener('focusout', event => {
                const destino = (event as FocusEvent).relatedTarget as Node | null;
                if (!esMovil() && (!destino || !item.contains(destino))) {
                    hideDropdown(dropdown, item);
                    item.querySelector('.sidebar-item-button')?.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // Asegurar que el submenú esté oculto inicialmente
        hideDropdown(dropdown, item);
    });

    // Gestionar tooltips para items sin submenús
    const simpleItems = document.querySelectorAll<HTMLElement>('.sidebar-item:not(:has(ul[id^="dropdown-"]))');
    simpleItems.forEach(simpleItem => {
        const tooltip = simpleItem.querySelector<HTMLElement>('.tooltip-sidebar');
        if (!tooltip) {
            return;
        }

        simpleItem.addEventListener('mouseenter', () => {
            // Solo mostrar tooltip si el sidebar está contraído
            const sidebar = document.querySelector('#sidebar');
            if (sidebar?.classList.contains('w-16')) {
                tooltip.style.visibility = 'visible';
                tooltip.style.opacity = '1';
            }
        });

        simpleItem.addEventListener('mouseleave', () => {
            tooltip.style.visibility = 'hidden';
            tooltip.style.opacity = '0';
        });
    });

    initSidebarSections();
}

/**
 * Limpia los event listeners existentes
 */
function cleanup(): void {
    if (hoverTimeout) {
        clearTimeout(hoverTimeout);
        hoverTimeout = null;
    }
    if (showTimeout) {
        clearTimeout(showTimeout);
        showTimeout = null;
    }
    hideAllDropdowns();
}

// Reajustar el submenú abierto si cambia el tamaño de la ventana
window.addEventListener('resize', () => {
    if (currentOpenDropdown && _currentParentItem) {
        fitDropdownToViewport(currentOpenDropdown, _currentParentItem);
    }
});

// Inicializar cuando el DOM esté listo
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSidebarDropdowns);
} else {
    initSidebarDropdowns();
}

// Re-inicializar después de navegación SPA
document.addEventListener('spa:component:updated', () => {
    cleanup();
    setTimeout(initSidebarDropdowns, 150);
});

// En móvil, elegir una opción cierra el menú. Se espera al clic completo para no cortar la navegación
document.addEventListener('click', event => {
    const sidebar = document.querySelector('#sidebar');
    const enlace = event
        .composedPath()
        .find(n => n instanceof Element && n.matches('a[href], versa-link') && sidebar?.contains(n));
    if (!enlace || !esMovil()) {
        return;
    }
    setTimeout(() => {
        hideAllDropdowns();
        sidebar?.classList.add('hidden');
        document.querySelector('#sidebarBackdrop')?.classList.add('hidden');
        document.querySelector('#toggleAsideHamburger')?.classList.remove('rotate-90');
        document.querySelector('#toggleAside')?.setAttribute('aria-expanded', 'false');
    }, 0);
});

// Cerrar todos los dropdowns al hacer clic fuera del sidebar
document.addEventListener('click', event => {
    const target = event.target as HTMLElement;
    const sidebar = document.querySelector('#sidebar');
    if (sidebar && !sidebar.contains(target)) {
        hideAllDropdowns();
    }
});

// Escritorio: Escape cierra el submenú abierto y devuelve el foco a su botón
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || esMovil() || !currentOpenDropdown) {
        return;
    }
    const boton = currentOpenDropdown.closest('.sidebar-item')?.querySelector<HTMLElement>('.sidebar-item-button');
    hideAllDropdowns();
    boton?.focus();
});

// Escape cierra el drawer móvil y devuelve el foco al botón que lo abrió
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !esMovil()) {
        return;
    }
    const sidebar = document.querySelector('#sidebar');
    if (!sidebar || sidebar.classList.contains('hidden')) {
        return;
    }
    hideAllDropdowns();
    sidebar.classList.add('hidden');
    document.querySelector('#sidebarBackdrop')?.classList.add('hidden');
    document.querySelector('#toggleAsideHamburger')?.classList.remove('rotate-90');
    const toggle = document.querySelector<HTMLButtonElement>('#toggleAside');
    toggle?.setAttribute('aria-expanded', 'false');
    toggle?.focus();
});

// Drawer móvil modal: abierto en móvil, el contenido de atrás queda inerte y el sidebar se anuncia como diálogo.
// Se observa la clase `hidden` de #sidebar para cubrir todas las formas de abrir y cerrar (botón, fondo,
// Elegir una opción, Escape, cambiar el tamaño de la ventana) sin repetir la lógica en cada una.
let observadorDrawer: MutationObserver | null = null;

function sincronizarDrawerModal(): void {
    const sidebar = document.querySelector<HTMLElement>('#sidebar');
    const main = document.querySelector<HTMLElement>('#main');
    if (!sidebar || !main) {
        return;
    }
    const abierto = esMovil() && !sidebar.classList.contains('hidden');
    if (abierto === sidebar.hasAttribute('aria-modal')) {
        return;
    }
    main.inert = abierto;
    if (abierto) {
        sidebar.setAttribute('role', 'dialog');
        sidebar.setAttribute('aria-modal', 'true');
        sidebar.querySelector<HTMLElement>('a[href], button, [tabindex]:not([tabindex="-1"])')?.focus();
    } else {
        sidebar.removeAttribute('role');
        sidebar.removeAttribute('aria-modal');
        if (sidebar.contains(document.activeElement)) {
            document.querySelector<HTMLElement>('#toggleAside')?.focus();
        }
    }
}

function observarDrawer(): void {
    observadorDrawer?.disconnect();
    const sidebar = document.querySelector('#sidebar');
    if (!sidebar) {
        return;
    }
    observadorDrawer = new MutationObserver(sincronizarDrawerModal);
    observadorDrawer.observe(sidebar, { attributes: true, attributeFilter: ['class'] });
    sincronizarDrawerModal();
}

observarDrawer();
document.addEventListener('spa:component:updated', observarDrawer);
window.addEventListener('resize', sincronizarDrawerModal);

export default initSidebarDropdowns;

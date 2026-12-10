/*
 * Visor de documentos dentro de la página: nunca se sale del panel. Un <dialog> nativo (foco atrapado, Esc cierra)
 * que muestra un PDF en un iframe o un XML legible (con sangría), con imprimir/copiar y descargar. Es único para
 * el panel entero y se crea al primer uso.
 */

let dialogo: HTMLDialogElement | null = null;

// Botones de solo ícono: el nombre va en aria-label y en el title (tooltip)
const BOTON =
    'inline-flex size-10 items-center justify-center rounded-lg text-lg text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700 cursor-pointer';

const crear = (): HTMLDialogElement => {
    const d = document.createElement('dialog');
    d.className =
        'm-auto w-[min(1100px,96vw)] h-[92dvh] max-w-none max-h-none p-0 rounded-xl bg-white dark:bg-gray-800 shadow-2xl backdrop:bg-gray-900/60 border border-gray-200 dark:border-gray-700';
    d.setAttribute('aria-labelledby', 'visorTitulo');
    d.innerHTML = `
        <div class="flex h-full flex-col">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-4 py-2.5 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/80 rounded-t-xl">
                <h2 id="visorTitulo" class="truncate text-base font-semibold text-gray-900 dark:text-white"></h2>
                <div class="flex items-center gap-1.5">
                    <button type="button" data-accion="imprimir" class="${BOTON}" aria-label="Imprimir" title="Imprimir">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                    </button>
                    <button type="button" data-accion="copiar" class="${BOTON}" aria-label="Copiar" title="Copiar">
                        <i class="bi bi-clipboard" aria-hidden="true"></i>
                    </button>
                    <a data-accion="descargar" class="${BOTON}" aria-label="Descargar" title="Descargar" download>
                        <i class="bi bi-download" aria-hidden="true"></i>
                    </a>
                    <button type="button" data-accion="cerrar" class="${BOTON}" aria-label="Cerrar el visor" title="Cerrar">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                    <span id="visorAviso" class="sr-only" role="status" aria-live="polite"></span>
                </div>
            </div>
            <iframe class="w-full flex-1 bg-gray-100 dark:bg-gray-900 rounded-b-xl border-0" title="Documento PDF"></iframe>
            <pre class="hidden flex-1 overflow-auto bg-gray-50 p-4 font-mono text-[0.8125rem] leading-relaxed text-gray-800 dark:bg-gray-900 dark:text-gray-200 rounded-b-xl" tabindex="0" aria-label="Contenido del XML"></pre>
        </div>`;
    d.querySelector('[data-accion="cerrar"]')?.addEventListener('click', () => d.close());
    d.querySelector('[data-accion="imprimir"]')?.addEventListener('click', () =>
        d.querySelector('iframe')?.contentWindow?.print(),
    );
    d.querySelector('[data-accion="copiar"]')?.addEventListener('click', async () => {
        const texto = d.querySelector('pre')?.textContent ?? '';
        const icono = d.querySelector('[data-accion="copiar"] i');
        const aviso = d.querySelector('#visorAviso');
        try {
            await navigator.clipboard.writeText(texto);
            // El ícono pasa a un visto un momento y se anuncia a los lectores de pantalla
            icono?.classList.replace('bi-clipboard', 'bi-clipboard-check');
            if (aviso) {
                aviso.textContent = 'Copiado';
            }
            setTimeout(() => {
                icono?.classList.replace('bi-clipboard-check', 'bi-clipboard');
                if (aviso) {
                    aviso.textContent = '';
                }
            }, 1500);
        } catch {
            // Sin permiso de portapapeles: queda el botón Descargar
        }
    });
    // Clic fuera del contenido (en el fondo) cierra
    d.addEventListener('click', evento => {
        if (evento.target === d) {
            d.close();
        }
    });
    // Al cerrar se descarga el contenido: no queda cargado
    d.addEventListener('close', () => {
        const iframe = d.querySelector('iframe');
        if (iframe) {
            iframe.src = 'about:blank';
        }
        const pre = d.querySelector('pre');
        if (pre) {
            pre.textContent = '';
        }
    });
    document.body.append(d);
    return d;
};

const nombreArchivo = (titulo: string, extension: string): string =>
    `${titulo.replaceAll(/[^\w\-áéíóúñÁÉÍÓÚÑ ]+/g, '').trim() || 'documento'}.${extension}`;

/** Abre el visor en modo PDF o XML, con su título y su descarga. */
const mostrar = (modo: 'pdf' | 'xml', url: string, titulo: string): HTMLDialogElement => {
    dialogo ??= crear();
    const d = dialogo;
    const pdf = modo === 'pdf';
    d.querySelector('iframe')?.classList.toggle('hidden', !pdf);
    d.querySelector('pre')?.classList.toggle('hidden', pdf);
    // Con style y no con la clase hidden: la clase inline-flex de los botones la pisaría
    const imprimir = d.querySelector<HTMLElement>('[data-accion="imprimir"]');
    const copiar = d.querySelector<HTMLElement>('[data-accion="copiar"]');
    if (imprimir && copiar) {
        imprimir.style.display = pdf ? '' : 'none';
        copiar.style.display = pdf ? 'none' : '';
    }
    const titular = d.querySelector('#visorTitulo');
    if (titular) {
        titular.textContent = titulo;
    }
    const descarga = d.querySelector<HTMLAnchorElement>('[data-accion="descargar"]');
    if (descarga) {
        descarga.href = url;
        descarga.download = nombreArchivo(titulo, modo);
    }
    if (!d.open) {
        d.showModal();
    }
    return d;
};

/** Muestra un PDF o vista HTML imprimible del panel en el visor, sin salir de la página. */
export const verPdf = (url: string, titulo = 'Documento'): void => {
    const iframe = mostrar('pdf', url, titulo).querySelector('iframe');
    if (iframe) {
        iframe.src = url;
    }
};

/** Un XML con una etiqueta por línea y sangría por nivel (solo para leerlo: el archivo se descarga tal cual). */
const ordenarXml = (texto: string): string => {
    const doc = new DOMParser().parseFromString(texto, 'application/xml');
    if (doc.querySelector('parsererror')) {
        return texto;
    }
    const lineas: string[] = [];
    const recorrer = (nodo: Element, nivel: number): void => {
        const sangria = '  '.repeat(nivel);
        const atributos = [...nodo.attributes].map(a => ` ${a.name}="${a.value}"`).join('');
        const hijos = [...nodo.children];
        const textoPropio = [...nodo.childNodes]
            .filter(n => n.nodeType === Node.TEXT_NODE)
            .map(n => n.textContent?.trim() ?? '')
            .join('');
        if (hijos.length === 0) {
            lineas.push(
                textoPropio === ''
                    ? `${sangria}<${nodo.tagName}${atributos}/>`
                    : `${sangria}<${nodo.tagName}${atributos}>${textoPropio}</${nodo.tagName}>`,
            );
            return;
        }
        lineas.push(`${sangria}<${nodo.tagName}${atributos}>`);
        hijos.forEach(hijo => recorrer(hijo, nivel + 1));
        lineas.push(`${sangria}</${nodo.tagName}>`);
    };
    recorrer(doc.documentElement, 0);
    return lineas.join('\n');
};

/** Muestra un XML del panel en el visor, legible y con sangría, sin salir de la página. */
export const verXml = async (url: string, titulo = 'Documento XML'): Promise<void> => {
    const pre = mostrar('xml', url, titulo).querySelector('pre');
    if (!pre) {
        return;
    }
    pre.textContent = 'Cargando…';
    try {
        const respuesta = await fetch(url, { credentials: 'same-origin' });
        if (!respuesta.ok) {
            throw new Error(String(respuesta.status));
        }
        // Los XML del SII van en ISO-8859-1: se decodifican con la codificación que declaran
        const bytes = await respuesta.arrayBuffer();
        const declarada =
            /encoding="([^"]+)"/i.exec(new TextDecoder('latin1').decode(bytes.slice(0, 200)))?.[1] ?? 'utf8';
        pre.textContent = ordenarXml(new TextDecoder(declarada).decode(bytes));
    } catch {
        pre.textContent = 'No se pudo cargar el XML. Intenta descargarlo con el botón Descargar.';
    }
};

/** Descarga un archivo sin abrir otra pestaña. */
export const descargar = (url: string): void => {
    const enlace = document.createElement('a');
    enlace.href = url;
    enlace.download = '';
    document.body.append(enlace);
    enlace.click();
    enlace.remove();
};

/** Un archivo cualquiera sin salir del panel: PDF y XML en el visor, el resto se descarga. */
export const abrirArchivo = async (url: string, titulo = 'Documento'): Promise<void> => {
    const extension = url.split('?')[0]?.split('.').pop()?.toLowerCase() ?? '';
    if (extension === 'pdf') {
        verPdf(url, titulo);
        return;
    }
    if (extension === 'xml') {
        await verXml(url, titulo);
        return;
    }
    descargar(url);
};

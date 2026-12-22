// Clases e íconos del panel (los de empresaForm, MailSection y dashConfigSettings) para las pantallas de DTE,
// Facturación e incidencias
// Botones: en teléfono miden al menos 44 px de alto (objetivo táctil); desde sm vuelven a su alto normal

export const INPUT =
    'bg-gray-50 border border-gray-300 text-gray-900 sm:text-sm rounded-lg focus:ring-brand/30 focus:border-brand block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-brand/30 dark:focus:border-brand';

export const LABEL = 'block mb-2 text-sm font-medium text-gray-900 dark:text-white';

export const BTN_PRIMARY =
    'text-white bg-brand hover:bg-brand-600 focus:ring-4 focus:outline-hidden focus:ring-brand/30 font-medium rounded-lg text-sm px-5 py-2.5 min-h-11 sm:min-h-0 justify-center text-center inline-flex items-center gap-2 dark:bg-brand dark:hover:bg-brand-600 dark:focus:ring-brand-600 cursor-pointer disabled:opacity-50';

export const BTN_SAVE =
    'text-white bg-green-700 hover:bg-green-800 focus:ring-4 focus:outline-hidden focus:ring-brand/30 font-medium rounded-lg text-sm px-5 py-2.5 min-h-11 sm:min-h-0 justify-center text-center inline-flex items-center dark:bg-green-600 dark:hover:bg-green-700 dark:focus:ring-green-800 disabled:opacity-50';

export const BTN_SECONDARY =
    'text-gray-900 bg-white border border-gray-300 hover:bg-gray-100 focus:ring-4 focus:outline-hidden focus:ring-gray-100 font-medium rounded-lg text-sm px-5 py-2.5 min-h-11 sm:min-h-0 justify-center inline-flex items-center gap-2 dark:bg-gray-800 dark:text-white dark:border-gray-600 dark:hover:bg-gray-700 dark:focus:ring-gray-700';

// Pestañas (dashConfigSettings) y filtros tipo píldora (empresaList)
export const tabClass = (activa: boolean): string =>
    `px-4 py-2 text-sm font-medium transition-colors ${
        activa
            ? 'text-brand border-b-2 border-brand'
            : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'
    }`;

export const pillClass = (activa: boolean): string =>
    `px-4 py-2 rounded-lg text-sm font-bold transition-all ${
        activa
            ? 'bg-white dark:bg-black text-black dark:text-white shadow-xs'
            : 'text-gray-500 hover:text-gray-900 dark:hover:text-gray-300'
    }`;

// Tarjeta de un indicador
export const STAT = 'p-4 rounded-lg border border-gray-200 bg-white dark:bg-gray-800 dark:border-gray-700';

const HOME =
    '<svg class="w-3 h-3 me-2.5" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="m19.707 9.293-2-2-7-7a1 1 0 0 0-1.414 0l-7 7-2 2a1 1 0 0 0 1.414 1.414L2 10.414V18a2 2 0 0 0 2 2h3a1 1 0 0 0 1-1v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4a1 1 0 0 0 1 1h3a2 2 0 0 0 2-2v-7.586l.293.293a1 1 0 0 0 1.414-1.414Z"/></svg>';
const CHEVRON =
    '<svg class="w-3 h-3 text-gray-400 mx-1" fill="none" viewBox="0 0 6 10" xmlns="http://www.w3.org/2000/svg"><path d="m1 9 4-4-4-4" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>';

/** Las migas del breadcrumb: Home, luego cada [título, enlace]; el último va sin enlace. */
export const migas = (
    panelUrl: string,
    ...items: [string, string?][]
): { type: string; title: string; icon: string; link: string }[] => [
    { type: 'link', title: 'Home', icon: HOME, link: `/${panelUrl}/dashboard` },
    ...items.map(([title, link]) => ({ type: link ? 'link' : 'text', title, icon: CHEVRON, link: link ?? '' })),
];

export const ICONO_DOCUMENTO =
    "<svg class='w-6 h-6 text-gray-800 dark:text-white' aria-hidden='true' xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24'><path stroke='currentColor' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M10 3v4a1 1 0 0 1-1 1H5m4 8h6m-6-4h6m4-8v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7.914a1 1 0 0 1 .293-.707l3.914-3.914A1 1 0 0 1 9.914 3H18a1 1 0 0 1 1 1Z'/></svg>";

export const ICONO_NOTIFICACIONES =
    "<svg class='w-6 h-6 text-gray-800 dark:text-white' aria-hidden='true' xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24'><path stroke='currentColor' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 5.365V3m0 2.365a5.338 5.338 0 0 1 5.133 5.368v1.8c0 2.386 1.867 2.982 1.867 4.175 0 .593 0 1.193-.538 1.193H5.538c-.538 0-.538-.6-.538-1.193 0-1.193 1.867-1.789 1.867-4.175v-1.8A5.338 5.338 0 0 1 12 5.365ZM8.733 18c.094.852.306 1.54.944 2.112a3.48 3.48 0 0 0 4.646 0c.638-.572 1.236-1.26 1.33-2.112h-6.92Z'/></svg>";

export const ICONO_FACTURACION =
    "<svg class='w-6 h-6 text-gray-800 dark:text-white' aria-hidden='true' xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24'><path stroke='currentColor' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M8 7V6a1 1 0 0 1 1-1h11a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1h-1M3 18v-7a1 1 0 0 1 1-1h11a1 1 0 0 1 1 1v7a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1Zm8-3.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z'/></svg>";

export const ICONO_INCIDENCIAS =
    "<svg class='w-6 h-6 text-gray-800 dark:text-white' aria-hidden='true' xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24'><path stroke='currentColor' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 13V8m0 8h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'/></svg>";

export const TIPOS: Record<number, string> = {
    33: 'Factura electrónica',
    34: 'Factura exenta electrónica',
    56: 'Nota de débito',
    61: 'Nota de crédito',
    52: 'Guía de despacho',
    39: 'Boleta electrónica',
    41: 'Boleta exenta',
    43: 'Liquidación-factura',
    46: 'Factura de compra',
    110: 'Factura de exportación',
    111: 'Nota de débito de exportación',
    112: 'Nota de crédito de exportación',
};

// Un negativo (notas de crédito) va como -$23.800, no $-23.800
export const clp = (n: number | string | null | undefined): string => {
    if (n === null || n === undefined) {
        return '—';
    }
    const valor = Number(n);
    return `${valor < 0 ? '-' : ''}$${Math.abs(valor).toLocaleString('es-CL')}`;
};

/**
 * Números en formato chileno: punto de miles y coma decimal (1.234.567,89), para los inputs
 * de monto/cantidad (ver comun/montoClInput.vue, su contraparte visual).
 * parseNumeroCl lee texto ya formateado en CL y también el punto decimal habitual (1234.56):
 * con ambos separadores manda la convención CL, y un punto entre grupos de tres dígitos es
 * de miles (1.234 = 1234; para 1,234 se escribe con coma). Vacío o inválido vale 0.
 * formatearNumeroCl muestra el valor en es-CL; con decimales < 0 no redondea (hasta 6).
 */
export const parseNumeroCl = (texto: string): number => {
    const limpio = texto.trim().replaceAll(/[$\s]/g, '');
    if (limpio === '' || limpio === '-') {
        return 0;
    }
    const negativo = limpio.startsWith('-');
    const sinSigno = negativo ? limpio.slice(1) : limpio;
    let normalizado = sinSigno;
    if (sinSigno.includes(',') && sinSigno.includes('.')) {
        normalizado = sinSigno.replaceAll('.', '').replaceAll(',', '.');
    } else if (sinSigno.includes(',')) {
        const partes = sinSigno.split(',');
        normalizado =
            partes.length > 2 ? `${partes.slice(0, -1).join('')}.${partes.at(-1) ?? ''}` : sinSigno.replace(',', '.');
    } else if (/^\d{1,3}(\.\d{3})+$/.test(sinSigno)) {
        normalizado = sinSigno.replaceAll('.', '');
    } else if ((sinSigno.match(/\./g) ?? []).length > 1) {
        const partes = sinSigno.split('.');
        normalizado = `${partes.slice(0, -1).join('')}.${partes.at(-1) ?? ''}`;
    }
    const valor = Number(normalizado);
    if (!Number.isFinite(valor)) {
        return 0;
    }
    return negativo ? -valor : valor;
};

export const formatearNumeroCl = (valor: number, decimales = 0): string => {
    const numero = Number.isFinite(valor) ? valor : 0;
    const opciones: Intl.NumberFormatOptions =
        decimales < 0
            ? { minimumFractionDigits: 0, maximumFractionDigits: 6 }
            : { minimumFractionDigits: decimales, maximumFractionDigits: decimales };
    return new Intl.NumberFormat('es-CL', opciones).format(numero);
};

/** Un archivo como base64 sin el prefijo data:. */
export const base64 = (archivo: File): Promise<string> =>
    new Promise(resolve => {
        const lector = new FileReader();
        lector.addEventListener('load', () => resolve(String(lector.result).split(',')[1] ?? ''));
        lector.readAsDataURL(archivo);
    });

// Botones del pie de un modal (empresaForm)
export const BTN_MODAL_OK =
    'text-white bg-brand-600 hover:bg-brand-700 focus:ring-4 focus:outline-hidden focus:ring-brand/30 rounded-lg text-sm px-5 py-2.5 min-h-11 sm:min-h-0 justify-center text-center inline-flex items-center dark:bg-brand dark:hover:bg-brand-600 dark:focus:ring-brand-600 disabled:opacity-50';

export const BTN_MODAL_CANCEL =
    'text-white bg-corporate-orange-700 hover:bg-corporate-orange-800 focus:ring-4 focus:outline-hidden focus:ring-corporate-orange-300 rounded-lg text-sm px-5 py-2.5 min-h-11 sm:min-h-0 justify-center text-center inline-flex items-center dark:bg-corporate-orange-600 dark:hover:bg-corporate-orange-700 dark:focus:ring-corporate-orange-800';

// RUT chileno con su dígito verificador (módulo 11), con o sin puntos: '76.192.083-9', '11111111-1'
/** El RUT como lo guarda y lo exige el SII: sin puntos ni espacios, K mayúscula y con guion (760864285 → 76086428-5) */
export const normalizarRut = (rut: string): string => {
    const limpio = rut.replaceAll(/[.\s]/g, '').toUpperCase();
    return limpio.includes('-') || limpio.length < 2 ? limpio : `${limpio.slice(0, -1)}-${limpio.slice(-1)}`;
};

export const rutValido = (rut: string): boolean => {
    const limpio = normalizarRut(rut);
    const partes = /^(\d{1,8})-([\dK])$/.exec(limpio);
    if (!partes) {
        return false;
    }
    let suma = 0;
    let factor = 2;
    for (const digito of [...(partes[1] ?? '')].toReversed()) {
        suma += Number(digito) * factor;
        factor = factor === 7 ? 2 : factor + 1;
    }
    const resto = 11 - (suma % 11);
    const esperado = ({ 10: 'K', 11: '0' } as Record<number, string>)[resto] ?? String(resto);
    return partes[2] === esperado;
};

// Las mismas cuentas que Dte::detalle y Dte::totales (lo que va a quedar en el documento)
// En boletas los precios incluyen IVA; en el resto son netos
export interface LineaDte {
    QtyItem: number;
    PrcItem: number;
    DescuentoPct?: number;
    IndExe?: number;
}
export const montoLinea = (l: LineaDte): number => {
    const bruto = Number(l.QtyItem) * Number(l.PrcItem);
    return Math.round(bruto) - Math.round((bruto * Number(l.DescuentoPct ?? 0)) / 100);
};
export type DescuentoGlobalA = 'todo' | 'afecto' | 'exento';
interface OpcionesDescuentoGlobal {
    descuentoGlobalPct?: number;
    descuentoGlobalA?: DescuentoGlobalA;
}
export const totalesDte = (
    tipo: number,
    lineas: LineaDte[],
    { descuentoGlobalPct = 0, descuentoGlobalA = 'todo' }: OpcionesDescuentoGlobal = {},
): { neto: number; exento: number; iva: number; total: number } => {
    // Cada parte con su descuento, redondeado como Dte::aplicarGlobales
    const conDescuento = (monto: number, parte: 'afecto' | 'exento'): number =>
        descuentoGlobalA === 'todo' || descuentoGlobalA === parte
            ? monto - Math.round((monto * descuentoGlobalPct) / 100)
            : monto;
    const bruto = lineas.filter(l => !l.IndExe).reduce((s, l) => s + montoLinea(l), 0);
    const brutoExento = lineas.filter(l => l.IndExe === 1).reduce((s, l) => s + montoLinea(l), 0);
    // Factura y boleta exentas: todo es exento
    if (tipo === 34 || tipo === 41) {
        const exento = conDescuento(bruto + brutoExento, 'exento');
        return { neto: 0, exento, iva: 0, total: exento };
    }
    const afecto = conDescuento(bruto, 'afecto');
    const exento = conDescuento(brutoExento, 'exento');
    if (tipo === 39) {
        const neto = Math.round(afecto / 1.19);
        return { neto, exento, iva: afecto - neto, total: afecto + exento };
    }
    const iva = Math.round(afecto * 0.19);
    return { neto: afecto, exento, iva, total: afecto + exento + iva };
};

// Impuestos adicionales, específicos y retenciones de IVA (GET /dte/api/impuestos, la tabla del SII de Impuestos.php)
export interface ImpuestoDte {
    codigo: number;
    nombre: string;
    // Null en los específicos (diésel, gasolina, gas): su monto lo informa quien emite
    tasa: number | null;
    tipo: 'adicional' | 'especifico' | 'retencion';
}
export interface LineaConImpuesto extends LineaDte {
    CodImpAdic?: number | '';
}
// Los mismos cálculos que Dte::impuestos: cada código sobre el neto de sus líneas no exentas
export const impuestosDte = ({
    tipo,
    lineas,
    catalogo,
    especificos,
    descuentoGlobalPct = 0,
    descuentoGlobalA = 'todo',
    baseFaenamiento = 0,
}: {
    tipo: number;
    lineas: LineaConImpuesto[];
    catalogo: ImpuestoDte[];
    especificos: Record<number, number>;
    descuentoGlobalPct?: number;
    descuentoGlobalA?: DescuentoGlobalA;
    // El IVA anticipado por faenamiento (17) va sobre el monto base informado, no sobre la línea (Dte::impuestos)
    baseFaenamiento?: number;
}): { codigo: number; nombre: string; tasa: number | null; monto: number; resta: boolean }[] => {
    const bases = new Map<number, number>();
    // En la factura de compra una línea sin código retiene el IVA completo (15)
    for (const l of lineas.filter(linea => !linea.IndExe)) {
        const codigo = l.CodImpAdic ? Number(l.CodImpAdic) : (tipo === 46 && 15) || null;
        if (codigo !== null) {
            bases.set(codigo, (bases.get(codigo) ?? 0) + montoLinea(l));
        }
    }
    // El descuento global cambia la base de cada impuesto en la misma proporción que lo afecto (Dte::impuestos)
    const bruto = lineas.filter(l => !l.IndExe).reduce((s, l) => s + montoLinea(l), 0);
    const afecto = descuentoGlobalA === 'exento' ? bruto : bruto - Math.round((bruto * descuentoGlobalPct) / 100);
    return [...bases].flatMap(([codigo, sinDescuento]) => {
        const proporcional = bruto > 0 ? Math.round((sinDescuento * afecto) / bruto) : sinDescuento;
        const base = codigo === 17 ? baseFaenamiento : proporcional;
        const imp = catalogo.find(i => i.codigo === codigo);
        if (!imp) {
            return [];
        }
        const monto = imp.tasa === null ? Number(especificos[codigo] ?? 0) : Math.round((base * imp.tasa) / 100);
        return [{ codigo, nombre: imp.nombre, tasa: imp.tasa, monto, resta: imp.tipo === 'retencion' }];
    });
};

// Una opción de comun/sugerencias.vue (el tipo vive aquí: importado desde un .vue, el compilador lo toma por componente)
export interface Sugerencia {
    valor: string;
    titulo: string;
    detalle?: string;
}

// Documentos que se pueden referenciar (TpoDocRef del SII): documentos tributarios y de respaldo de la venta
export const TIPOS_REFERENCIA: [string, string][] = [
    ['801', 'Orden de compra'],
    ['802', 'Nota de pedido'],
    ['803', 'Contrato'],
    ['HES', 'Hoja de entrada de servicios (HES)'],
    ['804', 'Resolución'],
    ['805', 'Proceso ChileCompra'],
    ['806', 'Ficha ChileCompra'],
    ['807', 'DUS'],
    ['808', 'B/L (conocimiento de embarque)'],
    ['809', 'AWB (guía aérea)'],
    ['810', 'MIC/DTA'],
    ['811', 'Carta de porte'],
    ['812', 'Resolución del SNA'],
    ['813', 'Pasaporte'],
    ['814', 'Certificado de depósito Bolsa de Productos'],
    ['815', 'Vale de prenda Bolsa de Productos'],
    ['820', 'Registro de Acuerdos con Plazo de Pago Excepcional'],
    ['33', 'Factura electrónica'],
    ['34', 'Factura exenta electrónica'],
    ['52', 'Guía de despacho electrónica'],
    ['56', 'Nota de débito electrónica'],
    ['61', 'Nota de crédito electrónica'],
    ['30', 'Factura (papel)'],
    ['50', 'Guía de despacho (papel)'],
];

// Forma (FmaPago) y medio de pago (MedioPago) del SII
export const FORMAS_PAGO: [number, string][] = [
    [1, 'Contado'],
    [2, 'Crédito'],
    [3, 'Sin costo (entrega gratuita)'],
];
export const MEDIOS_PAGO: [string, string][] = [
    ['EF', 'Efectivo'],
    ['PE', 'Transferencia o depósito a cuenta corriente'],
    ['TC', 'Tarjeta de crédito o débito'],
    ['CH', 'Cheque'],
    ['CF', 'Cheque a fecha'],
    ['LT', 'Letra'],
    ['OT', 'Otro'],
];

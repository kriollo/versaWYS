<docs lang="JSDoc">
/**
 * @preserve
 * @typedef {Object} Props
 * @property {String} id - Id de la tabla
 * @property {String} tablaTitle - Titulo de la tabla
 * @property {String} urlData - Url de la data
 * @property {Boolean} refreshData - Refrescar data
 * @property {Number} totalRegisters - Total de registros
 * @property {String} externalFilters - Filtros externos
 * @property {String} fieldOrder - Campo de orden
 */
</docs>

<script setup lang="ts">
    import {
        computed,
        getCurrentInstance,
        nextTick,
        onMounted,
        onUnmounted,
        reactive,
        ref,
        toRefs,
        watch,
        watchEffect,
    } from 'vue';

    import check from '@/dashboard/js/components/check.vue';
    import dropDown from '@/dashboard/js/components/dropDown.vue';
    import loader from '@/dashboard/js/components/loader.vue';
    import { createXlsxFromJson } from '@/dashboard/js/composables/useXlsx';
    import { API_RESPONSE_CODES, GLOBAL_CONSTANTS, PAGINATION } from '@/dashboard/js/constants';
    import { sanitizeSvgContent, versaFetch, VersaToast } from '@/dashboard/js/functions';
    import { formatDate } from '@/dashboard/js/utils/DateUtils';
    import type { AccionData, actionsType } from '@/dashboard/types/versaTypes';

    // Tipos para las columnas de la tabla
    interface ActionButton {
        id: string;
        title: string;
        action: string;
        icon: string;
        class: string;
        condition?: string;
        condition_value?: string | number | boolean;
        type?: 'up' | 'down' | 'edit'; // Para posición o archivo
        loader?: string; // Nombre del campo que indica carga
        menu?: string; // Sección del menú "⋯": el botón va ahí en vez de en la fila
    }

    /**
     * Ajustes por proyecto, en `window.AppConfig.tabla` (layout.twig): el componente es el mismo en todos.
     * perPage, smallLine: valores por omisión. botonesEnFila: filtros del slot en una fila.
     * recargarAlFiltrar: un filtro externo nuevo recarga solo. dobleClicAccion: doble clic abre ver o editar.
     * montosDerecha: montos alineados a la derecha. altoAutomatico: la tabla usa el alto libre (true).
     * accionesFijas: columna de acciones fija al hacer scroll (true). textoSobreMarca: 'blanco' o 'negro'.
     * estados: { tipoDeColumna: { valor: { texto, clase, icono } } }.
     */
    interface EstadoBadge {
        texto: string;
        clase: string;
        icono: string;
    }
    interface ConfigTabla {
        botonesEnFila?: boolean;
        recargarAlFiltrar?: boolean;
        dobleClicAccion?: boolean;
        montosDerecha?: boolean;
        altoAutomatico?: boolean;
        accionesFijas?: boolean;
        textoSobreMarca?: 'blanco' | 'negro';
        estados?: Record<string, Record<string, EstadoBadge>>;
    }
    const configTabla = ((globalThis as any).AppConfig?.tabla ?? {}) as ConfigTabla;
    const textoMarca = configTabla.textoSobreMarca === 'negro' ? 'text-black' : 'text-white';
    const hoverMarca = configTabla.textoSobreMarca === 'negro' ? 'hover:text-black' : 'hover:text-white';

    interface TableColumn {
        field: string;
        title: string;
        type:
            | 'status'
            | 'affirmative'
            | 'datetime'
            | 'svg'
            | 'actions'
            | 'position'
            | 'file'
            | 'text'
            | 'currency'
            | 'money'
            | 'checkbox'
            | 'progress'
            | 'progressring'
            | 'link'
            | 'image'
            | 'badge'
            | 'copy'
            | 'color'
            | 'rating'
            | 'qr'
            | 'date'
            | 'number'
            | (string & {}); // Estados propios del proyecto (AppConfig.tabla.estados)
        buttons?: ActionButton[];
        visible?: boolean;
        fija?: boolean; // Columna fija a la derecha al hacer scroll
        export?: boolean; // Para exportación Excel
        config?: any; // Configuración adicional (ej. decimales)
        valueAditional?: string; // Valor adicional (ej. % o MB)
        moneda?: string; // Campo de la fila con el código de moneda (currency/money)
        action?: string; // Acción al hacer clic (qr)
    }

    interface ColspanColumn {
        col: number;
        title: string;
        type?: string;
    }

    // Tipo para las filas de datos
    interface RowData {
        id: string | number;
        [key: string]: any;
    }

    interface Props {
        id?: string;
        tablaTitle?: string;
        urlData: string;
        refreshData?: boolean;
        totalRegisters?: number;
        externalFilters?: string;
        fieldOrder?: string;
        orderDirection?: 'asc' | 'desc';
        PerPage?: number;
        showPerPage?: boolean;
        showExportExcel?: boolean;
        showSearch?: boolean;
        itemSelected?: any;
        smallLine?: boolean;
        /** La tabla ocupa el alto disponible y hace scroll por dentro: filtros y paginación quedan a la vista */
        altoFijo?: boolean;
        multipleSelected?: boolean;
        perPage?: number;
    }

    const props = withDefaults(defineProps<Props>(), {
        id: 'table',
        tablaTitle: '',
        refreshData: false,
        externalFilters: '',
        fieldOrder: 'id',
        orderDirection: 'asc',
        perPage: () => (globalThis as any).AppConfig?.tabla?.perPage ?? 10,
        showPerPage: true,
        showExportExcel: true,
        showSearch: true,
        smallLine: () => (globalThis as any).AppConfig?.tabla?.smallLine ?? false,
        altoFijo: false,
        multipleSelected: false,
    });
    const tablaTitle = computed(() => props.tablaTitle);
    const emit = defineEmits(['accion', 'update:totalRegisters', 'rowDblClick']);

    const slots = defineSlots();

    const msg = ref('Cargando...');
    const url = computed(() => props.urlData);
    const refresh = computed(() => props.refreshData);
    const externalFilters = computed(() => props.externalFilters);
    const idTable = computed(() => props.id);
    const fieldOrder = computed(() => props.fieldOrder);
    const perPage = computed(() => props.perPage);

    const { showPerPage, showExportExcel, showSearch, itemSelected, smallLine, multipleSelected } = toRefs(props);

    const multipleSelectedValue = computed(() => Boolean(multipleSelected.value));
    const itemSelectedValue = computed(() => itemSelected.value ?? null);

    const loading = ref(false);
    const loadingData = ref(false);

    const showPerPages = [...PAGINATION.PER_PAGE_OPTIONS];
    const data = reactive({
        data: [] as RowData[],
        columns: [] as TableColumn[],
        colspan: [] as ColspanColumn[],
        meta: {
            total: 0,
            per_page: perPage.value,
            page: 1,
            total_pages: 0,
            filter: '',
            from: 0,
            to: 0,
            order: [`${fieldOrder.value}`, props.orderDirection],
        },
    });

    watch(
        () => data.meta.per_page,
        () => {
            setPerPage(data.meta.per_page);
        },
    );

    // --- Responsive Functionality ---
    // Mobile first: bajo ANCHO_TARJETAS px de contenedor cada fila es una tarjeta (columna: valor)
    // Más ancho, la vista compacta muestra las columnas que caben (medidas de verdad) y el resto se expande con «+»
    const ANCHO_TARJETAS = 672;
    const tarjetas = ref(false);
    const anchoContenedor = ref(0);
    const anchosColumna = reactive<Record<string, number>>({});
    const expandedRows = reactive<Record<string | number, boolean>>({});
    const tableContainer = ref<HTMLElement | null>(null);
    // Auto: compacta sola en pantallas angostas (teléfono); el botón la fija en compacta o normal
    const viewMode = ref<'auto' | 'compact' | 'normal'>('auto');

    let resizeObserver: ResizeObserver | null = null;

    const checkAllValue = ref(false);

    // --- Utility Functions ---
    const formatCurrency = (value: number | string, currency: string = 'CLP') => {
        const num = Number(value);
        return new Intl.NumberFormat('es-CL', {
            style: 'currency',
            currency,
            maximumFractionDigits: 0,
        }).format(num || 0);
    };

    const formatFecha = (fecha: unknown): string => {
        const partes = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(fecha ?? ''));
        return partes === null ? '—' : `${partes[3]}-${partes[2]}-${partes[1]}`;
    };
    const formatCantidad = (valor: unknown): string =>
        (Number(valor ?? 0) || 0).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    const esEstado = (tipo: string): boolean => Boolean(configTabla.estados?.[tipo]);
    const estadoBadge = (tipo: string, valor: unknown): EstadoBadge =>
        // Las columnas booleanas llegan como true/false: se leen como 1/0
        configTabla.estados?.[tipo]?.[String(typeof valor === 'boolean' ? Number(valor) : valor)] ?? {
            texto: valor === null || valor === undefined || valor === '' ? '—' : String(valor),
            clase: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
            icono: 'bi-dash-circle',
        };
    // En tarjetas, la primera columna de texto (el nombre) es el título: no necesita etiqueta
    const TITULO_TARJETA = 'text-base font-semibold text-gray-900 dark:text-white';
    const esTituloTarjeta = (col: TableColumn): boolean =>
        getVisibleColumns.value[0]?.field === col.field && (col.type === undefined || col.type === 'text');
    const esFija = (col: TableColumn): boolean =>
        col.fija ?? (col.type === 'actions' && configTabla.accionesFijas !== false);
    // Un proyecto puede registrar su visor (window.versaAbrirArchivo); sin él, el enlace abre otra pestaña
    const abrirArchivoFila = (event: MouseEvent, url: string, nombre?: string) => {
        const abrir = (globalThis as any).versaAbrirArchivo;
        if (typeof abrir === 'function') {
            event.preventDefault();
            abrir(url, nombre);
        }
    };

    const getFileTypeIcon = (filename: string) => {
        if (!filename) {
            return 'bi-file-earmark';
        }
        const ext = filename.split('.').pop()?.toLowerCase();
        switch (ext) {
            case 'pdf': {
                return 'bi-file-earmark-pdf text-red-500';
            }
            case 'xls':
            case 'xlsx':
            case 'csv': {
                return 'bi-file-earmark-excel text-green-500';
            }
            case 'doc':
            case 'docx': {
                return 'bi-file-earmark-word text-brand';
            }
            case 'png':
            case 'jpg':
            case 'jpeg':
            case 'gif':
            case 'svg': {
                return 'bi-file-earmark-image text-purple-500';
            }
            case 'zip':
            case 'rar': {
                return 'bi-file-earmark-zip text-yellow-600';
            }
            default: {
                return 'bi-file-earmark-text text-gray-400';
            }
        }
    };

    const copyText = async (text: string) => {
        if (!text) {
            return;
        }
        try {
            await navigator.clipboard.writeText(text);
            VersaToast.fire({
                icon: 'success',
                title: '¡Copiado al portapapeles!',
            });
        } catch {
            VersaToast.fire({
                icon: 'error',
                title: 'No se pudo copiar el texto',
            });
        }
    };

    // --- Selection Functionality ---
    const isRowSelected = (row: RowData) => {
        if (!multipleSelectedValue.value || !itemSelectedValue.value?.itemsSelected) {
            return false;
        }
        const fieldCompare = itemSelectedValue.value.fieldCompare || 'id';
        return itemSelectedValue.value.itemsSelected.includes(row[fieldCompare]);
    };

    // El check de la cabecera refleja la página visible: marcado solo si todas sus filas están seleccionadas
    watch(
        [() => data.data, () => itemSelectedValue.value?.itemsSelected],
        () => {
            checkAllValue.value = data.data.length > 0 && data.data.every(row => isRowSelected(row));
        },
        { deep: true },
    );

    const toggleRowSelection = (row: RowData, selected: boolean) => {
        if (!multipleSelectedValue.value) {
            return;
        }

        const fieldCompare = itemSelectedValue.value?.fieldCompare || 'id';
        const itemValue = row[fieldCompare];
        const newSelectedItems = [...(itemSelectedValue.value?.itemsSelected || [])];

        if (selected) {
            if (!newSelectedItems.includes(itemValue)) {
                newSelectedItems.push(itemValue);
            }
        } else {
            const index = newSelectedItems.indexOf(itemValue);
            if (index !== -1) {
                newSelectedItems.splice(index, 1);
            }
        }

        emit('accion', {
            item: {
                ...itemSelectedValue.value,
                itemsSelected: newSelectedItems,
            },
            accion: 'setSelectedItems',
        });
    };

    const toggleAllRows = (selected: boolean) => {
        if (!multipleSelectedValue.value) {
            return;
        }

        const fieldCompare = itemSelectedValue.value?.fieldCompare || 'id';
        let newSelectedItems = [...(itemSelectedValue.value?.itemsSelected || [])];

        if (selected) {
            // Añadir todos los de la página actual que no estén
            data.data.forEach(row => {
                const itemValue = row[fieldCompare];
                if (!newSelectedItems.includes(itemValue)) {
                    newSelectedItems.push(itemValue);
                }
            });
        } else {
            // Quitar todos los de la página actual
            const currentPageIds = new Set(data.data.map(row => row[fieldCompare]));
            newSelectedItems = newSelectedItems.filter(id => !currentPageIds.has(id));
        }

        emit('accion', {
            item: {
                ...itemSelectedValue.value,
                itemsSelected: newSelectedItems,
            },
            accion: 'setSelectedItems',
        });
    };

    // Las columnas con `visible: false` viajan al exportar, pero no se dibujan
    const columnasMostradas = computed(() => data.columns.filter(col => col.visible !== false));

    // Cuántas columnas de datos caben: suma los anchos medidos (estimados si aún no se dibujan) después de lo fijo
    const maxVisibleColumns = computed(() => {
        const columnas = columnasMostradas.value;
        const ancho = anchoContenedor.value;
        if (ancho <= 0) {
            return columnas.length;
        }
        const medida = (col: TableColumn): number => anchosColumna[col.field] ?? 140;
        const fijo =
            columnas.filter(col => col.type === 'actions').reduce((suma, col) => suma + medida(col), 0) +
            (multipleSelected.value ? 48 : 0);
        const datos = columnas.filter(col => col.type !== 'actions');
        const total = datos.reduce((suma, col) => suma + medida(col), 0);
        if (fijo + total <= ancho) {
            return datos.length;
        }
        // Al compactar se suma la columna del botón «+» (48 px)
        let usado = fijo + 48;
        let caben = 0;
        for (const col of datos) {
            usado += medida(col);
            if (usado > ancho) {
                break;
            }
            caben++;
        }
        return Math.max(caben, 1);
    });

    const shouldUseResponsiveMode = computed(() => {
        if (tarjetas.value) {
            return false;
        }
        if (viewMode.value === 'compact') {
            return true;
        }
        if (viewMode.value === 'normal') {
            return false;
        }
        return columnasMostradas.value.filter(col => col.type !== 'actions').length > maxVisibleColumns.value;
    });

    const getVisibleColumns = computed(() => {
        const isResponsive = shouldUseResponsiveMode.value;
        const columns = columnasMostradas.value;

        if (!isResponsive || columns.length === 0) {
            return columns;
        }

        let dataColumnCount = 0;
        return columns.filter(col => {
            if (col.type === 'actions') {
                return true;
            }
            if (dataColumnCount < maxVisibleColumns.value) {
                dataColumnCount++;
                return true;
            }
            return false;
        });
    });

    const getHiddenColumns = computed(() => {
        const isResponsive = shouldUseResponsiveMode.value;
        const columns = columnasMostradas.value;

        if (!isResponsive || columns.length === 0) {
            return [];
        }

        let dataColumnCount = 0;
        return columns.filter(col => {
            if (col.type === 'actions') {
                return false;
            }
            const isVisible = dataColumnCount < maxVisibleColumns.value;
            dataColumnCount++;
            return !isVisible;
        });
    });

    const toggleViewMode = () => {
        if (shouldUseResponsiveMode.value) {
            viewMode.value = 'normal';
        } else {
            viewMode.value = 'compact';
        }
        // Reset expansions
        Object.keys(expandedRows).forEach(key => {
            expandedRows[key] = false;
        });
    };

    const toggleRowExpansion = (row: RowData, index: number) => {
        const rowId = row.id ?? index;
        expandedRows[rowId] = !expandedRows[rowId];
    };

    // Doble clic en una fila: avisa a quien escucha @rowDblClick; con dobleClicAccion ejecuta ver o editar.
    // Nunca actúa sobre un control de la fila ni dispara acciones que modifican datos.
    const escuchaDobleClic = Boolean(getCurrentInstance()?.vnode.props?.onRowDblClick);
    const accionPrincipal = (row: RowData): string | undefined => {
        const columna = data.columns.find(col => col.type === 'actions' || col.field === 'actions');
        const disponibles = (columna?.buttons ?? []).filter(
            boton =>
                /^(ver|edit|show|view)/i.test(boton.action) &&
                (!boton.condition ||
                    String(boton.condition_value) === String((row as Record<string, unknown>)[boton.condition])),
        );
        return (disponibles.find(boton => /^ver/i.test(boton.action)) ?? disponibles[0])?.action;
    };
    const rowDblClick = (event: MouseEvent, row: RowData) => {
        if ((event.target as HTMLElement | null)?.closest('button, a, input, select, label, [role="button"]')) {
            return;
        }
        if (escuchaDobleClic) {
            emit('rowDblClick', row);
            return;
        }
        const principal = configTabla.dobleClicAccion ? accionPrincipal(row) : undefined;
        if (principal !== undefined) {
            emit('accion', { item: row, accion: principal });
        }
    };

    let cargaInicialHecha = false;
    const cajaTabla = ref<HTMLElement | null>(null);
    const pieTabla = ref<HTMLElement | null>(null);

    onMounted(async () => {
        // Con recarga por filtros, los filtros del slot emiten su valor al montarse antes de la primera carga
        if (configTabla.recargarAlFiltrar) {
            await nextTick();
        }
        cargaInicialHecha = true;
        getRefreshData();
        if (tableContainer.value) {
            resizeObserver = new ResizeObserver(entries => {
                for (const entry of entries) {
                    const { width } = entry.contentRect;
                    anchoContenedor.value = width;
                    tarjetas.value = width < ANCHO_TARJETAS;
                }
            });
            resizeObserver.observe(tableContainer.value);
        }
    });

    // Mide el ancho natural de cada columna dibujada como tabla (las ocultas conservan su última medida)
    // Se mide con la tabla a su ancho natural (no estirada al 100 %) y se restaura en el mismo frame
    // Un texto largo se ajusta en líneas, así que cada columna cuenta como máximo 320 px
    const medirColumnas = () => {
        const tabla = cajaTabla.value?.querySelector<HTMLElement>('table');
        if (tarjetas.value || !tabla) {
            return;
        }
        const previo = tabla.style.width;
        tabla.style.width = 'max-content';
        tabla.querySelectorAll<HTMLElement>('th[data-campo]').forEach(th => {
            const campo = th.dataset.campo ?? '';
            if (campo !== '') {
                anchosColumna[campo] = Math.min(th.offsetWidth, 320);
            }
        });
        tabla.style.width = previo;
    };
    watch(() => [data.columns, data.data, tarjetas.value], medirColumnas, { flush: 'post' });

    onUnmounted(() => {
        if (resizeObserver) {
            resizeObserver.disconnect();
        }
    });

    interface ResponseData {
        success: number;
        data: RowData[];
        columns: TableColumn[];
        colspan: ColspanColumn[];
        meta: {
            total: number;
            total_pages: number;
            from: number;
            to: number;
            filter: string;
        };
        message: string;
    }

    // URL de la petición con los parámetros codificados (un "&" o "#" en la búsqueda ya no rompe la query). Si
    // UrlData trae su propia query (page, filter...), esos valores mandan sobre los de la tabla.
    const urlConsulta = (cambios: Record<string, string | number> = {}) => {
        const [base = '', query = ''] = url.value.split('?');
        const params = new URLSearchParams(query);
        const valores = {
            page: data.meta.page,
            per_page: data.meta.per_page,
            filter: data.meta.filter,
            order: data.meta.order.join(','),
            externalFilters: externalFilters.value ?? '',
            ...cambios,
        };
        for (const [clave, valor] of Object.entries(valores)) {
            if (!params.has(clave) || clave in cambios) {
                params.set(clave, String(valor));
            }
        }
        return `${base}?${params}`;
    };

    // Búsqueda que muestran los datos actuales: si el input difiere, el botón Buscar se destaca
    const filtroAplicado = ref('');
    // Solo la última petición actualiza la tabla: al paginar u ordenar rápido, una respuesta lenta no pisa a la nueva
    let ultimaPeticion = 0;
    const getRefreshData = async () => {
        const peticion = ++ultimaPeticion;
        loadingData.value = true;
        const filtro = data.meta.filter;
        const response = (await versaFetch({ url: urlConsulta(), method: 'GET' })) as unknown as ResponseData;
        if (peticion !== ultimaPeticion) {
            return;
        }
        filtroAplicado.value = filtro;

        data.data = [];
        data.columns = [];
        if (API_RESPONSE_CODES.SUCCESS === response.success) {
            data.data = response.data;
            data.columns = response.columns;
            data.colspan = response.colspan ?? [];

            data.meta.total = response.meta.total;
            data.meta.total_pages = response.meta.total_pages;
            data.meta.from = response.meta.from;
            data.meta.to = response.meta.to;
            // No sobrescribir el filtro del usuario con la respuesta del servidor
            // Data.meta.filter = response.meta.filter;

            if (data.data.length === GLOBAL_CONSTANTS.ZERO) {
                msg.value = 'No hay registros para mostrar';
            }
        } else {
            msg.value = response.message;
        }
        loadingData.value = false;
    };

    watch(url, () => {
        getRefreshData();
    });

    watch(
        () => refresh.value,
        () => {
            getRefreshData();
        },
    );

    watch(externalFilters, () => {
        if (!configTabla.recargarAlFiltrar || !cargaInicialHecha) {
            return;
        }
        data.meta.page = 1;
        getRefreshData();
    });

    const model = defineModel();

    watchEffect(() => {
        model.value = data.meta.total;
    });

    const exportExcelPage = async () => {
        loading.value = true;
        const newDataExport = data.data.map((item: any) => {
            const newItem: Record<string, any> = {};
            data.columns.forEach((col: TableColumn) => {
                if ((col as any)?.export) {
                    newItem[col.field] = (item as any)[col.field];
                }
            });
            return newItem;
        });

        await createXlsxFromJson(newDataExport, idTable.value);
        loading.value = false;
    };

    const exportExcelAll = async () => {
        loading.value = true;
        try {
            // Exporta lo que se ve: la búsqueda aplicada, no lo que quedó escrito sin buscar
            const response = await versaFetch({
                url: urlConsulta({ page: 1, per_page: data.meta.total, filter: filtroAplicado.value }),
                method: 'GET',
            });
            if (!response.data || !Array.isArray(response.data)) {
                return;
            }

            const newData = response.data.map((item: any) => {
                const newItem: Record<string, any> = {};
                data.columns.forEach((col: TableColumn) => {
                    if ((col as any)?.export) {
                        newItem[col.field] = (item as any)[col.field];
                    }
                });
                return newItem;
            });

            await createXlsxFromJson(newData, idTable.value);
        } finally {
            loading.value = false;
        }
    };

    const sanitizeSvgLocal = (str: string) => sanitizeSvgContent(str);

    const modelExcel = ref('Excel');
    const accion = (accionData: AccionData) => {
        const { item, from, accion } = accionData;
        const actions: actionsType = {
            setButtonValue: () => {
                if ('excel' === from) {
                    if ('Exportar Página' === item) {
                        exportExcelPage();
                    } else {
                        exportExcelAll();
                    }
                    modelExcel.value = 'Excel';
                }
            },
            default: () => emit('accion', { item, accion }),
        };
        const fn = actions[accion] || actions.default;
        if ('function' === typeof fn) {
            fn();
        }
    };

    const clearFiler = () => {
        data.meta.filter = '';
        data.meta.page = 1;
        getRefreshData();
    };
    const setPerPage = (per_page: number) => {
        data.meta.page = 1;
        data.meta.per_page = per_page;

        getRefreshData();
    };
    const setFilter = () => {
        data.meta.filter = data.meta.filter.trim();
        data.meta.page = 1;

        getRefreshData();
    };
    const filtroPendiente = computed(() => data.meta.filter.trim() !== filtroAplicado.value);
    // Esc en el buscador: borra lo escrito; si ya había una búsqueda aplicada, la quita
    const escapeBuscar = () => (filtroAplicado.value ? clearFiler() : (data.meta.filter = ''));
    const setOrder = (field: string, order: string) => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        let orderLocal = order;
        if (data.meta.order[PAGINATION.ARRAY_FIRST_INDEX] !== field) {
            orderLocal = 'asc';
        }

        data.meta.order = [field, orderLocal];
        getRefreshData();
    };
    const changePage = (page: number | string) => {
        let goPage = 0;
        if ('siguiente' === page) {
            if (data.meta.page < data.meta.total_pages) {
                goPage = data.meta.page + PAGINATION.DEFAULT_PAGE;
            } else {
                return;
            }
        } else if ('anterior' === page) {
            if (PAGINATION.DEFAULT_PAGE < data.meta.page) {
                goPage = data.meta.page - PAGINATION.DEFAULT_PAGE;
            } else {
                return;
            }
        } else if (typeof page === 'number') {
            goPage = page;
        } else {
            return;
        }

        data.meta.page = goPage;

        getRefreshData();
    };
    const getLimitPages = computed(() => {
        const limit = 3;
        const { total_pages, page } = data.meta;
        const from = page - limit;
        const to = page + limit;

        if (PAGINATION.DEFAULT_PAGE > from) {
            if (total_pages < limit * PAGINATION.PAGES_LIMIT_MULTIPLIER) {
                const arr = Array.from({ length: total_pages }, (_, i) => i + PAGINATION.DEFAULT_PAGE);
                return arr;
            }
            const arr = Array.from(
                { length: limit * PAGINATION.PAGES_LIMIT_MULTIPLIER },
                (_, i) => i + PAGINATION.DEFAULT_PAGE,
            );
            return arr;
        }

        if (to > total_pages) {
            if (total_pages < limit * PAGINATION.PAGES_LIMIT_MULTIPLIER) {
                const arr = Array.from({ length: total_pages }, (_, i) => i + PAGINATION.DEFAULT_PAGE);
                return arr;
            }
            const arr = Array.from({ length: limit * PAGINATION.PAGES_LIMIT_MULTIPLIER }, (_, i) => total_pages - i);
            return arr.toReversed();
        }

        const arr = Array.from({ length: limit * PAGINATION.PAGES_LIMIT_MULTIPLIER }, (_, i) => from + i);
        return arr;
    });

    // Garantizar que siempre sea un array (ya lo es, pero forzar tipo y evitar undefined en template)
    const safeLimitPages = computed(() => getLimitPages.value ?? []);

    // Menú "⋯" de acciones: popover nativo (capa superior, no lo recorta el scroll de la tabla)
    const uidMenu = Math.random().toString(36).slice(2, 8);
    const visibleEnFila = (action: ActionButton, row: Record<string, unknown>) =>
        !action.condition || String(action.condition_value) === String(row[action.condition]);
    const gruposMenu = (buttons: ActionButton[], row: Record<string, unknown>) => {
        const grupos = new Map<string, ActionButton[]>();
        for (const b of buttons) {
            if (b.menu && visibleEnFila(b, row)) {
                grupos.set(b.menu, [...(grupos.get(b.menu) ?? []), b]);
            }
        }
        return [...grupos].map(([nombre, acciones]) => ({ nombre, acciones }));
    };
    // Abre el menú pegado al botón, hacia arriba si no cabe abajo
    const abrirMenu = (event: MouseEvent, id: string) => {
        const menu = document.querySelector<HTMLElement>(`#${id}`);
        const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
        if (!menu) {
            return;
        }
        menu.togglePopover();
        if (!menu.matches(':popover-open')) {
            return;
        }
        // Se abre hacia el lado con espacio y, si aun así no cabe, hace scroll (44 px: margen y barra de debug)
        const espacioAbajo = window.innerHeight - rect.bottom - 44;
        const espacioArriba = rect.top - 12;
        const arriba = menu.scrollHeight > espacioAbajo && espacioArriba > espacioAbajo;
        Object.assign(menu.style, {
            position: 'fixed',
            margin: '0',
            left: 'auto',
            right: `${window.innerWidth - rect.right}px`,
            top: arriba ? 'auto' : `${rect.bottom + 4}px`,
            bottom: arriba ? `${window.innerHeight - rect.top + 4}px` : 'auto',
            maxHeight: `${arriba ? espacioArriba : espacioAbajo}px`,
            overflowY: 'auto',
        });
    };
    const elegirDelMenu = (id: string, row: Record<string, unknown>, action: ActionButton) => {
        document.querySelector<HTMLElement>(`#${id}`)?.hidePopover();
        accion({ item: row, accion: action.action });
    };

    const computedActionClass = (action, row) => {
        if ('object' !== typeof action.class) {
            return action.class;
        }

        return action.class.condition_value === row[action.class.condition_field]
            ? action.class.active
            : action.class.inactive;
    };

    //Detectar cambios en itemSelected y crear clase para linea de la tabla
    const classLineTable = item => {
        if (multipleSelected.value) {
            if (itemSelected.value?.fieldCompare !== undefined) {
                if (
                    itemSelected.value.itemsSelected.some(
                        (/** @type {any} */ itemSelectedValue) =>
                            itemSelectedValue === item[itemSelected.value?.fieldCompare],
                    )
                ) {
                    // Update for new design: selected row style
                    return 'bg-brand/10 border-b border-brand dark:bg-brand/5 dark:border-brand/50';
                }
            }
            return 'bg-white border-b border-gray-100 dark:bg-[#0a0a0a] dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-900/50 transition-colors duration-200';
        }
        if (
            itemSelected.value?.fieldCompare !== undefined &&
            itemSelected.value[itemSelected.value?.fieldCompare] === item[itemSelected.value?.fieldCompare]
        ) {
            // Update for new design: selected row style
            return 'bg-brand/10 border-b border-brand dark:bg-brand/5 dark:border-brand/50';
        }
        return 'bg-white border-b border-gray-100 dark:bg-[#0a0a0a] dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-900/50 transition-colors duration-200';
    };

    //Funcion para convertir fecha
    const convertDate = (date: any) => {
        if (!date) {
            return '';
        }

        let dateString: string = '';

        // Si es un objeto PHP DateTime { date: "...", timezone_type: 3, timezone: "..." }
        if (typeof date === 'object' && date.date) {
            dateString = date.date;
        }
        // Si es un string JSON
        else if (typeof date === 'string' && date.includes('{')) {
            try {
                const parsed = JSON.parse(date);
                dateString = parsed.date ?? '';
            } catch {
                return '';
            }
        }
        // Si es un string de fecha normal
        else if (typeof date === 'string') {
            dateString = date;
        } else {
            return '';
        }

        const dateObj = new Date(dateString);
        return formatDate(dateObj);
    };
</script>

<template>
    <div ref="tableContainer" class="flex flex-col" :class="altoFijo ? 'flex-1 min-h-0 gap-3' : 'space-y-4'">
        <!-- Top Controls Section -->
        <div :class="configTabla.botonesEnFila ? 'flex flex-wrap items-end gap-3' : ''">
            <!-- Wrapper to separate slots from table controls if needed -->
            <slot name="buttons"></slot>
        </div>

        <div
            v-if="showPerPage || showExportExcel || showSearch"
            class="flex items-center justify-between flex-wrap gap-4 bg-white dark:bg-[#0a0a0a] p-4 rounded-2xl shadow-xs border border-gray-100 dark:border-gray-800">
            <div class="flex items-center gap-4">
                <!-- Dropdown por Pagina -->
                <dropDown
                    v-if="showPerPage"
                    v-model="data.meta.per_page"
                    key="per_page"
                    title="Mostrar"
                    from="per_page"
                    :list="showPerPages" />

                <!-- Dropdown Exportar Excel -->
                <dropDown
                    v-if="showExportExcel"
                    @update:model="accion"
                    v-model="modelExcel"
                    key="excel"
                    from="excel"
                    :list="['Exportar Página', 'Exportar todo']" />

                <!-- Botón Modo Vista (Responsive); en tarjetas no aplica -->
                <button
                    v-if="!tarjetas"
                    type="button"
                    @click="toggleViewMode"
                    class="flex items-center gap-2 px-4 py-2 text-sm font-bold rounded-xl transition-all border"
                    :class="
                        shouldUseResponsiveMode
                            ? 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50 dark:bg-[#0a0a0a] dark:text-gray-300 dark:border-gray-800 dark:hover:bg-gray-900'
                            : `bg-brand ${textoMarca} border-brand shadow-lg shadow-brand/20`
                    "
                    :title="
                        shouldUseResponsiveMode
                            ? 'Pasar a vista compacta (columnas adaptables)'
                            : 'Pasar a vista normal (todas las columnas)'
                    ">
                    <i
                        :class="shouldUseResponsiveMode ? 'bi bi-grid-fill' : 'bi bi-grid-3x3-gap'"
                        aria-hidden="true"></i>
                    <span class="hidden sm:inline">
                        {{ shouldUseResponsiveMode ? 'Vista Normal' : 'Vista Compacta' }}
                    </span>
                </button>
            </div>

            <!-- input buscar: Enter o la lupa (dentro del input) aplican la búsqueda; Esc la borra -->
            <div class="relative w-full md:w-auto" v-if="showSearch">
                <input
                    type="text"
                    :class="[
                        'block w-full md:w-80 p-3 pl-4 text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-brand focus:border-brand dark:bg-gray-900 dark:border-gray-700 dark:placeholder-gray-400 dark:text-white dark:focus:ring-brand dark:focus:border-brand outline-hidden transition-all placeholder-gray-500',
                        data.meta.filter ? 'pr-20' : 'pr-11',
                    ]"
                    :id="idTable + '_table-search-users'"
                    @keyup.enter="setFilter"
                    @keydown.esc="escapeBuscar"
                    placeholder="Buscar..."
                    aria-label="Buscar en la tabla"
                    v-model="data.meta.filter" />

                <div class="absolute inset-y-0 right-0 flex items-center gap-0.5 pr-1.5">
                    <button
                        v-if="data.meta.filter"
                        type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/20 transition-colors"
                        @click="clearFiler"
                        title="Limpiar búsqueda (Esc)"
                        aria-label="Limpiar búsqueda">
                        <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
                    </button>
                    <button
                        type="button"
                        :disabled="loadingData"
                        class="w-8 h-8 flex items-center justify-center rounded-lg transition-colors disabled:cursor-wait"
                        :class="
                            filtroPendiente
                                ? `bg-brand ${textoMarca}`
                                : 'text-gray-500 hover:text-gray-900 hover:bg-gray-200 dark:hover:text-white dark:hover:bg-gray-800'
                        "
                        title="Buscar (Enter)"
                        aria-label="Buscar"
                        @click="setFilter">
                        <span
                            v-if="loadingData"
                            class="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin"></span>
                        <i v-else class="bi bi-search text-sm" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Table Container -->
        <div
            ref="cajaTabla"
            tabindex="0"
            role="region"
            :aria-label="tablaTitle || 'Tabla de datos'"
            class="relative isolate overflow-auto rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-[#0a0a0a] w-full"
            :class="altoFijo ? 'flex-1' : ''">
            <table
                :id="'table_' + idTable"
                class="w-full text-sm text-left text-gray-500 dark:text-gray-400"
                :class="tarjetas ? 'block' : 'table-auto'">
                <caption
                    v-if="tablaTitle !== ''"
                    class="font-bold text-left text-gray-900 bg-white dark:text-white dark:bg-[#0a0a0a] border-b border-gray-100 dark:border-gray-800"
                    :class="[altoFijo ? 'px-4 py-2 text-sm' : 'px-4 py-3 text-base', tarjetas ? 'block' : '']">
                    <div class="flex justify-between items-center w-full">
                        <div class="flex items-center gap-2">
                            <div class="w-1 h-6 bg-brand rounded-full"></div>
                            {{ tablaTitle }}
                        </div>
                        <div>
                            <loader key="loadingData" v-if="loadingData"></loader>
                        </div>
                    </div>
                </caption>

                <!-- Colspan Header -->
                <thead
                    v-if="data.colspan && data.colspan.length && !shouldUseResponsiveMode && !tarjetas"
                    class="text-xs uppercase bg-gray-50 dark:bg-gray-900 text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th
                            :colspan="col.col"
                            scope="col"
                            v-for="col in data.colspan"
                            class="py-3 px-4 text-center font-bold tracking-wider">
                            {{ col.title }}
                        </th>
                    </tr>
                </thead>

                <!-- Main Header (en tarjetas cada valor lleva su título) -->
                <thead
                    v-if="!tarjetas"
                    class="sticky top-0 z-20 text-xs text-gray-600 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <!-- Columna de selección -->
                        <th v-if="multipleSelected" class="w-12 text-center py-4 px-2 select-none">
                            <div class="flex justify-center">
                                <check
                                    :id="`${idTable}-check-all`"
                                    v-model="checkAllValue"
                                    @update:modelValue="toggleAllRows" />
                            </div>
                        </th>

                        <!-- Columna de expansión (solo modo responsive) -->
                        <th
                            v-if="shouldUseResponsiveMode && getHiddenColumns.length > 0"
                            class="w-12 text-center py-4 px-2 select-none">
                            <i class="bi bi-plus-square text-brand/60" aria-hidden="true"></i>
                        </th>

                        <!--TODO: descartar columnas atributo visible: false-->
                        <th
                            scope="col"
                            v-for="col in getVisibleColumns"
                            :key="col.field"
                            :data-campo="col.field"
                            :class="[
                                smallLine ? 'py-2 px-3' : 'py-3 px-4',
                                'font-semibold hover:bg-gray-100 dark:hover:bg-white/5 transition-colors cursor-pointer group select-none',
                                esFija(col) ? 'sticky right-0 z-10 bg-gray-50 dark:bg-gray-900' : '',
                            ]"
                            @click="
                                col.type !== 'actions' && col.type !== 'file' && col.type !== 'position'
                                    ? setOrder(col.field, data.meta.order[1] === 'asc' ? 'desc' : 'asc')
                                    : null
                            ">
                            <div class="flex items-center gap-2">
                                {{ col.title }}
                                <div
                                    v-if="col.type !== 'actions' && col.type !== 'file' && col.type !== 'position'"
                                    class="flex flex-col opacity-30 group-hover:opacity-100 transition-opacity">
                                    <i
                                        class="bi bi-caret-up-fill text-[0.5rem] leading-none"
                                        :class="{
                                            'text-brand opacity-100':
                                                data.meta.order[0] === col.field && data.meta.order[1] === 'asc',
                                        }"
                                        aria-hidden="true"></i>
                                    <i
                                        class="bi bi-caret-down-fill text-[0.5rem] leading-none"
                                        :class="{
                                            'text-brand opacity-100':
                                                data.meta.order[0] === col.field && data.meta.order[1] === 'desc',
                                        }"
                                        aria-hidden="true"></i>
                                </div>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody :class="tarjetas ? 'block' : ''">
                    <tr class="text-center" :class="tarjetas ? 'block' : ''" v-if="data.data.length === 0">
                        <td
                            :class="tarjetas ? 'block' : ''"
                            :colspan="
                                shouldUseResponsiveMode && getHiddenColumns.length > 0
                                    ? getVisibleColumns.length + 1
                                    : getVisibleColumns.length
                            "
                            class="py-12">
                            <div class="flex flex-col items-center justify-center text-gray-400 dark:text-gray-600">
                                <i class="bi bi-inbox text-4xl mb-2 opacity-50" aria-hidden="true"></i>
                                <span class="text-base font-medium" v-html="msg"></span>
                            </div>
                        </td>
                    </tr>
                    <template :key="row.id ?? index" v-for="(row, index) in data.data">
                        <!-- Fila Principal -->
                        <tr
                            :class="[
                                classLineTable(row),
                                tarjetas ? 'block px-4 py-3 border-b border-gray-100 dark:border-gray-800' : '',
                            ]"
                            @dblclick="rowDblClick($event, row)">
                            <!-- Selección -->
                            <td
                                v-if="multipleSelected"
                                :class="tarjetas ? 'flex py-1' : 'text-center align-middle w-12 py-2 px-2'">
                                <div class="flex justify-center">
                                    <check
                                        :id="`check-${row.id ?? index}`"
                                        :model-value="isRowSelected(row)"
                                        @update:model-value="val => toggleRowSelection(row, val)" />
                                </div>
                            </td>

                            <!-- Botón expansión -->
                            <td
                                v-if="shouldUseResponsiveMode && getHiddenColumns.length > 0"
                                class="text-center align-middle w-12 py-2 px-2">
                                <button
                                    @click="toggleRowExpansion(row, index)"
                                    class="w-8 h-8 rounded-full flex items-center justify-center transition-all duration-300 shadow-xs border border-black/5 dark:border-white/5"
                                    :class="
                                        expandedRows[row.id ?? index]
                                            ? 'bg-red-500 text-white rotate-180 hover:bg-red-600'
                                            : `bg-brand ${textoMarca} hover:scale-110 active:scale-95`
                                    "
                                    :title="expandedRows[row.id ?? index] ? 'Contraer fila' : 'Ver más detalles'">
                                    <i
                                        :class="expandedRows[row.id ?? index] ? 'bi bi-dash' : 'bi bi-plus'"
                                        aria-hidden="true"></i>
                                </button>
                            </td>

                            <td
                                :class="
                                    tarjetas
                                        ? [
                                              'flex items-start gap-4 py-1.5 text-right',
                                              col.type === 'actions' ? 'justify-end pt-3' : 'justify-between',
                                              esTituloTarjeta(col) ? TITULO_TARJETA : '',
                                          ]
                                        : [
                                              smallLine ? 'py-2 px-3' : 'py-3 px-4',
                                              esFija(col) ? 'sticky right-0 z-10 bg-white dark:bg-[#0a0a0a]' : '',
                                          ]
                                "
                                :key="col.field"
                                v-for="col in getVisibleColumns">
                                <span
                                    v-if="tarjetas && col.type !== 'actions' && !esTituloTarjeta(col)"
                                    class="shrink-0 text-left text-sm text-gray-600 dark:text-gray-300">
                                    {{ col.title }}
                                </span>
                                <!--datetime-->
                                <div v-if="col.type === 'datetime'" class="font-mono text-xs">
                                    <span>{{ convertDate(row[col.field]) }}</span>
                                </div>
                                <!--status-->
                                <div v-else-if="col.type === 'status'">
                                    <span
                                        class="inline-flex items-center justify-center px-3 py-1 text-xs font-bold leading-none rounded-full border-2 transition-all"
                                        :class="
                                            row[col.field] == '1' ||
                                            row[col.field] == 'activo' ||
                                            row[col.field] == true ||
                                            row[col.field] == 'true' ||
                                            row[col.field] == 1
                                                ? 'bg-white text-black border-brand dark:bg-black dark:text-white dark:border-brand'
                                                : 'bg-gray-100 text-gray-500 border-gray-200 dark:bg-gray-800 dark:text-gray-500 dark:border-gray-700'
                                        ">
                                        <i
                                            class="bi mr-1"
                                            :class="
                                                row[col.field] == '1' ||
                                                row[col.field] == 'activo' ||
                                                row[col.field] == true ||
                                                row[col.field] == 1
                                                    ? 'bi-check-circle-fill'
                                                    : 'bi-dash-circle'
                                            "
                                            aria-hidden="true"></i>
                                        {{
                                            row[col.field] == '1' ||
                                            row[col.field] == 'activo' ||
                                            row[col.field] == true ||
                                            row[col.field] == 'true' ||
                                            row[col.field] == 1
                                                ? 'Activo'
                                                : 'Inactivo'
                                        }}
                                    </span>
                                </div>
                                <!--estados propios del proyecto (AppConfig.tabla.estados)-->
                                <div v-else-if="esEstado(col.type)">
                                    <span
                                        class="inline-flex items-center justify-center px-3 py-1 text-xs font-bold leading-none rounded-full"
                                        :class="estadoBadge(col.type, row[col.field]).clase">
                                        <i
                                            class="bi mr-1"
                                            :class="estadoBadge(col.type, row[col.field]).icono"
                                            aria-hidden="true"></i>
                                        {{ estadoBadge(col.type, row[col.field]).texto }}
                                    </span>
                                </div>
                                <!--affirmative-->
                                <div v-else-if="col.type === 'affirmative'" class="flex justify-start">
                                    <span
                                        class="inline-flex items-center justify-center px-3 py-1 text-xs font-bold leading-none rounded-full"
                                        :class="
                                            row[col.field] == '1' || row[col.field] == 'si' || row[col.field] == true
                                                ? 'bg-brand-100 text-brand-600 dark:bg-brand-900/30 dark:text-brand-300'
                                                : 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300'
                                        ">
                                        {{
                                            row[col.field] == '1' || row[col.field] == 'si' || row[col.field] == true
                                                ? 'Si'
                                                : 'No'
                                        }}
                                    </span>
                                </div>
                                <!--svg-->
                                <div v-else-if="col.type === 'svg'" class="flex justify-start">
                                    <svg
                                        class="w-[20px] h-[20px] text-gray-800 dark:text-white"
                                        :fill="row['fill'] == 1 || row['fill'] == true ? 'currentColor' : 'none'"
                                        height="24"
                                        v-html="sanitizeSvgLocal(row[col.field])"
                                        viewBox="0 0 24 24"
                                        width="24"
                                        xmlns="http://www.w3.org/2000/svg"></svg>
                                </div>
                                <!--currency / money-->
                                <div
                                    v-else-if="col.type === 'currency' || col.type === 'money'"
                                    class="font-mono font-bold"
                                    :class="configTabla.montosDerecha ? 'text-right' : ''">
                                    {{ formatCurrency(row[col.field], (col.moneda && row[col.moneda]) || 'CLP') }}
                                </div>
                                <!--date: DD-MM-AAAA / number: miles con punto-->
                                <div v-else-if="col.type === 'date'" class="whitespace-nowrap">
                                    {{ formatFecha(row[col.field]) }}
                                </div>
                                <div
                                    v-else-if="col.type === 'number'"
                                    class="font-mono"
                                    :class="configTabla.montosDerecha ? 'text-right' : ''">
                                    {{ formatCantidad(row[col.field]) }}
                                </div>
                                <!--file-->
                                <div v-else-if="col.type === 'file'" class="flex items-center gap-3">
                                    <div
                                        class="w-10 h-10 rounded-xl bg-gray-50 dark:bg-white/5 flex items-center justify-center border border-black/5 dark:border-white/5">
                                        <i
                                            :class="['bi text-xl', getFileTypeIcon(row[col.field])]"
                                            aria-hidden="true"></i>
                                    </div>
                                    <div class="flex flex-col">
                                        <a
                                            :href="row[col.field]"
                                            target="_blank"
                                            @click="
                                                abrirArchivoFila($event, row[col.field], row[col.config?.nameField])
                                            "
                                            class="text-sm font-semibold hover:text-brand transition-colors truncate max-w-[150px]">
                                            {{
                                                row[col.config?.nameField] ||
                                                row[col.field]?.split('/').pop() ||
                                                'Archivo'
                                            }}
                                        </a>
                                        <span
                                            v-if="col.valueAditional"
                                            class="text-[0.625rem] text-gray-500 uppercase font-black">
                                            {{ row[col.valueAditional] }}
                                        </span>
                                    </div>
                                    <!-- Botones de archivo -->
                                    <div v-if="col.buttons" class="flex gap-1 ml-auto">
                                        <button
                                            v-for="btn in col.buttons"
                                            :key="btn.id"
                                            @click="accion({ item: row, accion: btn.action })"
                                            class="w-7 h-7 flex items-center justify-center rounded-lg hover:bg-brand transition-all"
                                            :class="hoverMarca"
                                            :title="btn.title">
                                            <i :class="btn.icon"></i>
                                        </button>
                                    </div>
                                </div>
                                <!--progress-->
                                <div v-else-if="col.type === 'progress'" class="w-full min-w-[100px]">
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="text-[0.625rem] font-black uppercase text-gray-400">Progreso</span>
                                        <span class="text-[0.625rem] font-mono font-bold">{{ row[col.field] }}%</span>
                                    </div>
                                    <div class="w-full bg-gray-100 dark:bg-white/10 rounded-full h-1.5 overflow-hidden">
                                        <div
                                            class="h-full transition-all duration-1000"
                                            :class="[
                                                row[col.field] > 80
                                                    ? 'bg-brand'
                                                    : row[col.field] > 40
                                                      ? 'bg-brand'
                                                      : 'bg-red-500',
                                            ]"
                                            :style="{ width: `${row[col.field]}%` }"></div>
                                    </div>
                                </div>
                                <!--progressring-->
                                <div v-else-if="col.type === 'progressring'" class="flex justify-center">
                                    <div class="relative w-10 h-10">
                                        <svg class="w-full h-full -rotate-90" viewBox="0 0 36 36">
                                            <circle
                                                cx="18"
                                                cy="18"
                                                r="16"
                                                fill="none"
                                                class="stroke-gray-100 dark:stroke-white/10"
                                                stroke-width="3"></circle>
                                            <circle
                                                cx="18"
                                                cy="18"
                                                r="16"
                                                fill="none"
                                                class="stroke-brand transition-all duration-1000"
                                                stroke-width="3"
                                                stroke-dasharray="100 100"
                                                :stroke-dashoffset="100 - row[col.field]"
                                                stroke-linecap="round"></circle>
                                        </svg>
                                        <span
                                            class="absolute inset-0 flex items-center justify-center text-[0.5rem] font-black">
                                            {{ row[col.field] }}%
                                        </span>
                                    </div>
                                </div>
                                <!--link-->
                                <div v-else-if="col.type === 'link'">
                                    <button
                                        @click="accion({ item: row, accion: col.config?.action || 'link' })"
                                        class="text-sm font-bold text-brand hover:underline transition-all underline-offset-4">
                                        {{ row[col.field] }}
                                    </button>
                                </div>
                                <!--image-->
                                <div v-else-if="col.type === 'image'" class="flex justify-start">
                                    <div class="relative group/img">
                                        <img
                                            :src="row[col.field]"
                                            class="w-10 h-10 rounded-xl object-cover border border-black/10 dark:border-white/10 shadow-xs"
                                            @error="
                                                (e: any) =>
                                                    (e.target.src =
                                                        'https://ui-avatars.com/api/?name=' +
                                                        (row[col.config?.nameField] || 'NA') +
                                                        '&background=random')
                                            " />
                                    </div>
                                </div>
                                <!--badge-->
                                <div v-else-if="col.type === 'badge'" class="flex justify-start">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[0.625rem] font-black uppercase tracking-wider"
                                        :class="
                                            col.config?.classField
                                                ? row[col.config.classField]
                                                : col.config?.valueMap
                                                  ? col.config.valueMap[row[col.field]] ||
                                                    'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'
                                                  : col.config?.class ||
                                                    'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300'
                                        ">
                                        {{ row[col.field] }}
                                    </span>
                                </div>
                                <!--copy-->
                                <div v-else-if="col.type === 'copy'" class="flex items-center gap-2 group/copy">
                                    <span class="font-mono text-xs truncate max-w-[120px]">{{ row[col.field] }}</span>
                                    <button
                                        aria-label="Copiar"
                                        @click="copyText(row[col.field])"
                                        class="p-1.5 rounded-lg bg-gray-50 dark:bg-white/5 opacity-0 group-hover/copy:opacity-100 transition-all hover:bg-brand"
                                        :class="hoverMarca">
                                        <i class="bi bi-clipboard text-xs" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <!--color-->
                                <div v-else-if="col.type === 'color'" class="flex items-center gap-2">
                                    <div
                                        class="w-4 h-4 rounded-full border border-black/10 dark:border-white/20"
                                        :style="{ backgroundColor: row[col.field] }"></div>
                                    <span class="font-mono text-[0.625rem] uppercase text-gray-500">
                                        {{ row[col.field] }}
                                    </span>
                                </div>
                                <!--rating-->
                                <div v-else-if="col.type === 'rating'" class="flex gap-0.5 text-brand">
                                    <i
                                        v-for="i in 5"
                                        :key="i"
                                        class="bi"
                                        :class="i <= Number(row[col.field]) ? 'bi-star-fill' : 'bi-star'"
                                        aria-hidden="true"></i>
                                </div>
                                <!--qr-->
                                <div v-else-if="col.type === 'qr'" class="flex justify-start">
                                    <div
                                        class="w-10 h-10 p-1 bg-white rounded-lg border border-black/10 cursor-pointer hover:scale-110 transition-transform"
                                        @click="accion({ item: row, accion: col?.action || 'view-qr' })">
                                        <img
                                            v-if="row[col.field]"
                                            :src="row[col.field]"
                                            class="w-full h-full object-contain" />
                                    </div>
                                </div>
                                <!--position-->
                                <div
                                    v-else-if="col.type === 'position'"
                                    class="flex justify-between items-center gap-2">
                                    <span class="font-mono font-bold">{{ row[col.field] }}</span>
                                    <div class="flex items-center justify-center gap-1">
                                        <div v-for="action in col.buttons">
                                            <button
                                                :class="action.class"
                                                :key="action.id"
                                                :title="action.title"
                                                class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 transition-colors"
                                                @click="
                                                    accion({
                                                        item: {
                                                            ...row,
                                                            direction: action.type,
                                                        },
                                                        accion: action.action,
                                                    })
                                                "
                                                v-if="
                                                    !(
                                                        action.type === 'up' &&
                                                        data.meta.page === 1 &&
                                                        Number(index) === 0
                                                    ) &&
                                                    !(
                                                        action.type === 'down' &&
                                                        data.meta.page >= data.meta.total_pages &&
                                                        Number(index) === data.data.length - 1
                                                    )
                                                ">
                                                <i :class="action.icon"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <!--actions-->
                                <div
                                    v-else-if="col.type === 'actions'"
                                    class="flex items-center gap-2"
                                    :class="tarjetas ? 'flex-wrap justify-end' : 'justify-start'">
                                    <template v-for="action in (col.buttons ?? []).filter(b => !b.menu)">
                                        <!-- Loader condition -->
                                        <div
                                            v-if="action.loader && row[action.loader]"
                                            class="w-8 h-8 flex items-center justify-center">
                                            <i
                                                class="bi bi-arrow-repeat animate-spin text-brand"
                                                aria-hidden="true"></i>
                                        </div>
                                        <button
                                            v-else
                                            :class="[
                                                computedActionClass(action, row),
                                                tarjetas
                                                    ? 'inline-flex items-center gap-1.5 min-h-11 px-3 rounded-lg border border-current/30 text-sm font-medium'
                                                    : 'transform hover:scale-110 transition-transform duration-200',
                                            ]"
                                            :key="action.id"
                                            :title="action.title"
                                            :aria-label="action.title"
                                            @click="
                                                accion({
                                                    item: row,
                                                    accion: action.action,
                                                })
                                            "
                                            v-if="!action.condition || action.condition_value == row[action.condition]">
                                            <i :class="action.icon" aria-hidden="true"></i>
                                            <!-- En tarjetas hay espacio: la acción lleva su nombre (más fácil de entender) -->
                                            <span v-if="tarjetas || col.buttons?.some(b => b.menu)" class="ms-1">
                                                {{ action.title }}
                                            </span>
                                        </button>
                                    </template>
                                    <template v-if="gruposMenu(col.buttons ?? [], row).length > 0">
                                        <button
                                            type="button"
                                            title="Más acciones"
                                            aria-label="Más acciones"
                                            class="flex items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:hover:bg-gray-800 dark:hover:text-white"
                                            :class="
                                                tarjetas
                                                    ? 'min-h-11 gap-1 px-3 border border-gray-200 text-sm font-medium dark:border-gray-700'
                                                    : 'w-8 h-8'
                                            "
                                            @click="abrirMenu($event, `acciones-${uidMenu}-${index}`)">
                                            <i class="bi bi-three-dots-vertical text-xl" aria-hidden="true"></i>
                                            <span v-if="tarjetas">Más</span>
                                        </button>
                                        <div
                                            :id="`acciones-${uidMenu}-${index}`"
                                            popover
                                            class="w-64 p-1 rounded-xl border border-gray-200 bg-white text-gray-700 shadow-xl dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                                            <div
                                                v-for="grupo in gruposMenu(col.buttons ?? [], row)"
                                                :key="grupo.nombre">
                                                <p
                                                    class="px-3 pt-2 pb-1 text-[0.6875rem] font-bold uppercase tracking-wide text-gray-400">
                                                    {{ grupo.nombre }}
                                                </p>
                                                <button
                                                    v-for="action in grupo.acciones"
                                                    :key="action.action"
                                                    type="button"
                                                    class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-gray-100 dark:hover:bg-gray-800"
                                                    @click="elegirDelMenu(`acciones-${uidMenu}-${index}`, row, action)">
                                                    <i :class="action.icon" class="w-5 text-center"></i>
                                                    {{ action.title }}
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                <!--others-->
                                <div
                                    v-else
                                    :class="tarjetas && esTituloTarjeta(col) ? '' : 'text-gray-700 dark:text-gray-300'">
                                    {{ row[col.field] }}
                                </div>
                            </td>
                        </tr>

                        <!-- Fila de Detalles (Surgida en modo responsive) -->
                        <tr
                            v-if="
                                shouldUseResponsiveMode && expandedRows[row.id ?? index] && getHiddenColumns.length > 0
                            "
                            class="bg-gray-50/80 dark:bg-gray-900/40 border-b border-gray-100 dark:border-gray-800 animate-fade-in">
                            <td :colspan="getVisibleColumns.length + 1" class="p-0">
                                <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <div
                                        v-for="col in getHiddenColumns"
                                        :key="col.field"
                                        class="flex flex-col gap-2 p-3 rounded-xl bg-white/50 dark:bg-black/20 border border-black/5 dark:border-white/5">
                                        <span class="text-[0.625rem] font-black uppercase tracking-widest text-brand">
                                            {{ col.title }}
                                        </span>
                                        <div class="text-sm font-medium text-gray-800 dark:text-gray-200">
                                            <!-- Mismo render que en la celda normal para paridad de datos -->
                                            <template v-if="col.type === 'datetime'">
                                                <span class="font-mono">{{ convertDate(row[col.field]) }}</span>
                                            </template>
                                            <template v-else-if="col.type === 'status'">
                                                <span
                                                    class="inline-flex items-center justify-center px-3 py-1 text-xs font-bold leading-none rounded-full border-2 transition-all"
                                                    :class="
                                                        row[col.field] == '1' ||
                                                        row[col.field] == 'activo' ||
                                                        row[col.field] == true ||
                                                        row[col.field] == 'true' ||
                                                        row[col.field] == 1
                                                            ? 'bg-white text-black border-brand dark:bg-black dark:text-white dark:border-brand'
                                                            : 'bg-gray-100 text-gray-500 border-gray-200 dark:bg-gray-800 dark:text-gray-500 dark:border-gray-700'
                                                    ">
                                                    {{
                                                        row[col.field] == '1' ||
                                                        row[col.field] == 'activo' ||
                                                        row[col.field] == true ||
                                                        row[col.field] == 'true' ||
                                                        row[col.field] == 1
                                                            ? 'Activo'
                                                            : 'Inactivo'
                                                    }}
                                                </span>
                                            </template>
                                            <template v-else-if="col.type === 'affirmative'">
                                                <span
                                                    class="inline-flex items-center justify-center px-3 py-1 text-xs font-bold leading-none rounded-full"
                                                    :class="
                                                        row[col.field] == '1' ||
                                                        row[col.field] == 'si' ||
                                                        row[col.field] == true
                                                            ? 'bg-brand-100 text-brand-600 dark:bg-brand-900/30 dark:text-brand-300'
                                                            : 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300'
                                                    ">
                                                    {{
                                                        row[col.field] == '1' ||
                                                        row[col.field] == 'si' ||
                                                        row[col.field] == true
                                                            ? 'Si'
                                                            : 'No'
                                                    }}
                                                </span>
                                            </template>
                                            <template v-else-if="col.type === 'currency' || col.type === 'money'">
                                                <span class="font-mono font-bold">
                                                    {{
                                                        formatCurrency(
                                                            row[col.field],
                                                            (col.moneda && row[col.moneda]) || 'CLP',
                                                        )
                                                    }}
                                                </span>
                                            </template>
                                            <template v-else-if="col.type === 'date'">
                                                <span>{{ formatFecha(row[col.field]) }}</span>
                                            </template>
                                            <template v-else-if="col.type === 'number'">
                                                <span class="font-mono">{{ formatCantidad(row[col.field]) }}</span>
                                            </template>
                                            <template v-else-if="col.type === 'file'">
                                                <div class="flex items-center gap-2">
                                                    <i
                                                        :class="['bi', getFileTypeIcon(row[col.field])]"
                                                        aria-hidden="true"></i>
                                                    <a
                                                        :href="row[col.field]"
                                                        target="_blank"
                                                        @click="
                                                            abrirArchivoFila(
                                                                $event,
                                                                row[col.field],
                                                                row[col.config?.nameField],
                                                            )
                                                        "
                                                        class="hover:text-brand truncate max-w-[200px]">
                                                        {{
                                                            row[col.config?.nameField] ||
                                                            row[col.field]?.split('/').pop() ||
                                                            'Archivo'
                                                        }}
                                                    </a>
                                                </div>
                                            </template>
                                            <template
                                                v-else-if="col.type === 'progress' || col.type === 'progressring'">
                                                <div class="flex items-center gap-3 w-full max-w-[150px]">
                                                    <div
                                                        class="flex-1 bg-gray-100 dark:bg-white/10 rounded-full h-1.5 overflow-hidden">
                                                        <div
                                                            class="h-full bg-brand"
                                                            :style="{ width: `${row[col.field]}%` }"></div>
                                                    </div>
                                                    <span class="text-[0.625rem] font-mono font-bold">
                                                        {{ row[col.field] }}%
                                                    </span>
                                                </div>
                                            </template>
                                            <template v-else-if="col.type === 'link'">
                                                <button
                                                    @click="accion({ item: row, accion: col.config?.action || 'link' })"
                                                    class="text-sm font-bold text-brand hover:underline">
                                                    {{ row[col.field] }}
                                                </button>
                                            </template>
                                            <template v-else-if="col.type === 'image'">
                                                <img
                                                    :src="row[col.field]"
                                                    class="w-12 h-12 rounded-xl object-cover border border-black/10"
                                                    @error="
                                                        (e: any) =>
                                                            (e.target.src =
                                                                'https://ui-avatars.com/api/?name=' +
                                                                (row[col.config?.nameField] || 'NA'))
                                                    " />
                                            </template>
                                            <template v-else-if="col.type === 'badge'">
                                                <span
                                                    class="px-2.5 py-1 rounded-full text-[0.625rem] font-black uppercase tracking-wider"
                                                    :class="
                                                        col.config?.classField
                                                            ? row[col.config.classField]
                                                            : col.config?.valueMap
                                                              ? col.config.valueMap[row[col.field]] ||
                                                                'bg-gray-100 text-gray-700'
                                                              : col.config?.class || 'bg-gray-100 text-gray-700'
                                                    ">
                                                    {{ row[col.field] }}
                                                </span>
                                            </template>
                                            <template v-else-if="col.type === 'copy'">
                                                <div class="flex items-center gap-2">
                                                    <span class="font-mono text-sm">{{ row[col.field] }}</span>
                                                    <button
                                                        aria-label="Copiar"
                                                        @click="copyText(row[col.field])"
                                                        class="text-brand">
                                                        <i class="bi bi-clipboard" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </template>
                                            <template v-else-if="col.type === 'color'">
                                                <div class="flex items-center gap-2">
                                                    <div
                                                        class="w-5 h-5 rounded-full border"
                                                        :style="{ backgroundColor: row[col.field] }"></div>
                                                    <span class="font-mono text-xs">{{ row[col.field] }}</span>
                                                </div>
                                            </template>
                                            <template v-else-if="col.type === 'rating'">
                                                <div class="flex gap-1 text-brand">
                                                    <i
                                                        v-for="i in 5"
                                                        :key="i"
                                                        class="bi"
                                                        :class="
                                                            i <= Number(row[col.field]) ? 'bi-star-fill' : 'bi-star'
                                                        "
                                                        aria-hidden="true"></i>
                                                </div>
                                            </template>
                                            <template v-else-if="col.type === 'qr'">
                                                <div
                                                    class="w-16 h-16 p-1 bg-white rounded-lg border"
                                                    @click="accion({ item: row, accion: 'verQR' })">
                                                    <img :src="row[col.field]" class="w-full h-full object-contain" />
                                                </div>
                                            </template>
                                            <template v-else-if="col.type === 'svg'">
                                                <svg
                                                    class="w-[20px] h-[20px] text-gray-800 dark:text-white"
                                                    :fill="
                                                        row['fill'] == 1 || row['fill'] == true
                                                            ? 'currentColor'
                                                            : 'none'
                                                    "
                                                    height="24"
                                                    v-html="sanitizeSvgLocal(row[col.field])"
                                                    viewBox="0 0 24 24"
                                                    width="24"
                                                    xmlns="http://www.w3.org/2000/svg"></svg>
                                            </template>
                                            <template v-else-if="col.type === 'position'">
                                                <span class="font-mono font-bold">{{ row[col.field] }}</span>
                                            </template>
                                            <!-- others default -->
                                            <template v-else>
                                                {{ row[col.field] }}
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <nav
            v-show="Number(data.meta?.total ?? 0) > 0"
            ref="pieTabla"
            class="flex flex-col md:flex-row justify-between items-center w-full px-2 gap-4">
            <div
                class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 bg-white dark:bg-[#0a0a0a] px-4 py-2 rounded-xl shadow-xs border border-gray-100 dark:border-gray-800">
                <span>Mostrando</span>
                <span class="font-bold text-gray-900 dark:text-white">{{ data.meta.from || 0 }}</span>
                <span>al</span>
                <span class="font-bold text-gray-900 dark:text-white">{{ data.meta.to || 0 }}</span>
                <span>de</span>
                <span class="font-bold text-brand">{{ data.meta.total }}</span>
                <span>Resultados</span>
            </div>

            <ul
                class="inline-flex flex-wrap justify-center items-center -space-x-px text-sm bg-white dark:bg-[#0a0a0a] rounded-xl shadow-xs border border-gray-100 dark:border-gray-800 p-1">
                <template v-if="Array.isArray(getLimitPages)">
                    <li>
                        <a
                            class="flex items-center justify-center px-3 py-2 leading-tight text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white transition-colors rounded-lg mx-0.5"
                            :class="
                                1 == data.meta.page
                                    ? 'cursor-not-allowed opacity-50'
                                    : 'cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-800'
                            "
                            @click="changePage('anterior')">
                            <i class="bi bi-chevron-left" aria-hidden="true"></i>
                        </a>
                    </li>
                    <li v-if="safeLimitPages.length > 1 && (safeLimitPages[0] ?? 1) > 1">
                        <a
                            class="flex items-center justify-center px-3 py-2 mx-0.5 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 cursor-pointer transition-colors"
                            @click="changePage(1)">
                            1
                        </a>
                    </li>

                    <li v-if="safeLimitPages.length > 1 && (safeLimitPages[0] ?? 1) > 1">
                        <span class="px-2 text-gray-400">...</span>
                    </li>

                    <li v-for="page in safeLimitPages">
                        <a
                            v-if="data.meta.page == page"
                            class="flex items-center justify-center w-8 h-8 mx-0.5 text-black bg-brand font-bold rounded-lg shadow-xs cursor-default"
                            aria-current="page">
                            {{ page }}
                        </a>
                        <a
                            v-else
                            class="flex items-center justify-center w-8 h-8 mx-0.5 text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 rounded-lg cursor-pointer transition-colors"
                            @click="changePage(page)">
                            {{ page }}
                        </a>
                    </li>

                    <li v-if="data.meta.page < data.meta.total_pages">
                        <span class="px-2 text-gray-400">...</span>
                    </li>
                    <li
                        v-if="
                            data.meta.page < data.meta.total_pages &&
                            getLimitPages[getLimitPages.length - 1] != data.meta.total_pages
                        ">
                        <a
                            class="flex items-center justify-center px-3 py-2 mx-0.5 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 cursor-pointer transition-colors"
                            @click="changePage(data.meta.total_pages)">
                            {{ data.meta.total_pages }}
                        </a>
                    </li>

                    <li>
                        <a
                            class="flex items-center justify-center px-3 py-2 leading-tight text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white transition-colors rounded-lg mx-0.5"
                            :class="
                                data.meta.total_pages <= data.meta.page || data.meta.total_pages == undefined
                                    ? 'cursor-not-allowed opacity-50'
                                    : 'cursor-pointer hover:bg-gray-100 dark:hover:bg-gray-800'
                            "
                            @click="changePage('siguiente')">
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </a>
                    </li>
                </template>
            </ul>
        </nav>
    </div>
</template>

<docs lang="JSDoc">
/**
    * @preserve
    * @typedef {Object} Props
    * @property {String} id - Id de la tabla
    * @property {String} tablaTitle - Titulo de la tabla
    * @property {Array} columns - Columnas de la tabla. En { field, title, ordenarPor }, ordenarPor ordena por otro campo
    * @property {Array} dataInput - Datos de la tabla
    * @property {String} fieldOrder - Sin efecto: los datos llegan ordenados y el usuario reordena desde el encabezado
    * @property {Number} perPage - Registros por página
    * @property {Boolean} showPerPage - Mostrar registros por página
    * @property {Boolean} showExportExcel - Mostrar exportar a excel
    * @property {Boolean} showSearch - Mostrar campo de búsqueda
    * @property {Object} itemSelected - Item seleccionado
    * @property {Boolean} smallLine - Linea pequeña
    */
</docs>

<script setup lang="ts">
    import { computed, onMounted, onUnmounted, reactive, ref, toRefs, watch, watchEffect } from 'vue';

    import dropDown from '@/dashboard/js/components/dropDown.vue';
    import loader from '@/dashboard/js/components/loader.vue';
    import { GLOBAL_CONSTANTS, PAGINATION } from '@/dashboard/js/constants';

    interface ItemSelected {
        id: string;
        fieldCompare: string;
    }

    interface Colspan {
        title: string;
        colspan: number;
    }

    // Una columna es el título (la celda sale de la fila por posición) o { field, title } (por nombre)
    type Columna = string | { field: string; title: string; ordenarPor?: string };
    interface Props {
        id?: string;
        tablaTitle?: string;
        columns: Columna[];
        dataInput: any[];
        fieldOrder?: string;
        perPage?: number;
        showPerPage?: boolean;
        showExportExcel?: boolean;
        showSearch?: boolean;
        itemSelected?: ItemSelected;
        smallLine?: boolean;
        colspan?: Colspan[];
        reloadData?: boolean;
    }

    const props = withDefaults(defineProps<Props>(), {
        id: 'table',
        tablaTitle: '',
        fieldOrder: 'id',
        perPage: 10,
        showPerPage: true,
        showExportExcel: true,
        showSearch: true,
        smallLine: false,
        reloadData: false,
    });
    const emit = defineEmits(['accion', 'update:totalRegisters']);

    const loadingData = ref(false);

    const slots = defineSlots();

    const msg = ref('Cargando...');

    const {
        tablaTitle,
        id,
        perPage,
        showPerPage,
        showExportExcel,
        showSearch,
        itemSelected,
        smallLine,
        columns,
        dataInput,
        colspan,
        reloadData,
    } = toRefs(props);

    const columnsValue = computed(() => columns.value ?? []);
    const dataInputValue = computed(() => dataInput.value ?? []);
    const perPageValue = computed(() => perPage.value ?? 5);

    const showPerPages = [...PAGINATION.PER_PAGE_OPTIONS];

    interface Data {
        data: any[];
        columns: Columna[];
        colspan: string[];
        meta: {
            total: number;
            per_page: number;
            page: number;
            total_pages: number;
            filter: string;
            from: number;
            to: number;
            order: [string, 'asc' | 'desc'];
        };
    }

    const data = reactive<Data>({
        data: [] as any[],
        columns: [] as Columna[],
        colspan: [] as string[],
        meta: {
            total: 0,
            per_page: perPageValue.value,
            page: PAGINATION.DEFAULT_PAGE,
            total_pages: 0,
            filter: '',
            from: 0,
            to: 0,
            order: ['', 'asc'],
        },
    });

    const claveColumna = (col: Columna): string => (typeof col === 'string' ? col : col.field);
    const MESES = 'enero febrero marzo abril mayo junio julio agosto septiembre octubre noviembre diciembre'.split(' ');
    const comparador = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });

    // Las celdas llegan con formato: $1.234, 10,5, 31-12-2026 o «Noviembre 2026» se ordenan por su valor
    const valorOrden = (celda: unknown): number | string | null => {
        const texto = String(celda ?? '').trim();
        if (typeof celda === 'number' || texto === '' || texto === '—' || texto === '-') {
            return typeof celda === 'number' ? celda : null;
        }
        if (/^-?\$?\s?-?\d{1,3}(\.\d{3})+(,\d+)?%?$/.test(texto) || /^-?\$?\s?-?\d+([.,]\d+)?%?$/.test(texto)) {
            const miles = /\.\d{3}(\D|$)/.test(texto);
            return Number((miles ? texto.replaceAll('.', '') : texto).replaceAll(/[$\s%]/g, '').replace(',', '.'));
        }
        const fecha = /^(\d{1,2})[-/](\d{1,2})[-/](\d{4})(.*)$/.exec(texto);
        if (fecha) {
            return `${fecha[3]}-${fecha[2]?.padStart(2, '0')}-${fecha[1]?.padStart(2, '0')}${fecha[4]}`;
        }
        const [mes = '', anio = ''] = texto.toLowerCase().split(' ');
        return MESES.includes(mes) && /^\d{4}$/.test(anio)
            ? `${anio}-${String(MESES.indexOf(mes) + 1).padStart(2, '0')}`
            : texto;
    };

    const ordenarFilas = (filas: any[]): any[] => {
        const [clave, sentido] = data.meta.order;
        const indice = data.columns.findIndex(col => claveColumna(col) === clave);
        const col = data.columns[indice];
        if (clave === '' || col === undefined) {
            return filas;
        }
        const campo = typeof col === 'string' ? indice : (col.ordenarPor ?? col.field);
        const signo = sentido === 'asc' ? 1 : -1;
        return filas
            .map(fila => ({ fila, valor: valorOrden(fila[campo]) }))
            .toSorted(({ valor: a }, { valor: b }) => {
                // Sin dato, al final en ambos sentidos
                if (a === null || b === null) {
                    return Number(a === null) - Number(b === null);
                }
                return (
                    signo *
                    (typeof a === 'number' && typeof b === 'number' ? a - b : comparador.compare(String(a), String(b)))
                );
            })
            .map(({ fila }) => fila);
    };

    const dataTemp = ref<any[]>([]);
    const refreshData = () => {
        data.columns = columnsValue.value;

        if ('' !== data.meta.filter) {
            const filter = data.meta.filter.toLowerCase();
            dataTemp.value = dataInputValue.value.filter(item =>
                Object.values(item).some((value: unknown) => value?.toString().toLowerCase().includes(filter)),
            );
        } else {
            dataTemp.value = dataInputValue.value;
        }
        dataTemp.value = ordenarFilas(dataTemp.value);
        // Paginación
        const start = (data.meta.page - PAGINATION.DEFAULT_PAGE) * data.meta.per_page;
        const end = data.meta.page * data.meta.per_page;
        data.data = dataTemp.value.slice(start, end);

        data.meta.total = dataTemp.value.length;
        data.meta.total_pages = Math.ceil(data.meta.total / data.meta.per_page);
        data.meta.from = start + PAGINATION.DEFAULT_PAGE;
        data.meta.to = end > data.meta.total ? data.meta.total : end;

        if (GLOBAL_CONSTANTS.ZERO === data.meta.total) {
            msg.value = 'No se encontraron registros';
        }
    };

    watch(
        () => dataInput.value,
        () => {
            refreshData();
        },
    );

    watch(
        () => props.columns,
        () => {
            refreshData();
        },
        { immediate: true },
    );

    watch(
        () => data.meta.per_page,
        () => {
            setPerPage(data.meta.per_page);
        },
    );

    watch(
        () => props.reloadData,
        () => {
            refreshData();
        },
    );

    watchEffect(() => {
        emit('update:totalRegisters', data.meta?.total ?? GLOBAL_CONSTANTS.ZERO);
    });

    const clearFiler = () => {
        data.meta.filter = '';
        refreshData();
    };
    const setPerPage = (per_page: number) => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        data.meta.per_page = per_page;

        refreshData();
    };
    const setFilter = () => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        refreshData();
    };
    const setOrder = (col: Columna) => {
        const clave = claveColumna(col);
        const [actual, sentido] = data.meta.order;
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        data.meta.order = [clave, actual === clave && sentido === 'asc' ? 'desc' : 'asc'];
        refreshData();
    };
    // En tarjetas no hay encabezados: la columna se elige en una lista ('' = orden original)
    const elegirOrden = (e: Event) => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        data.meta.order = [(e.target as HTMLSelectElement).value, 'asc'];
        refreshData();
    };
    const invertirOrden = () => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;
        data.meta.order = [data.meta.order[0], data.meta.order[1] === 'asc' ? 'desc' : 'asc'];
        refreshData();
    };
    const sentidoOrden = (col: Columna): 'ascending' | 'descending' | undefined => {
        if (data.meta.order[0] !== claveColumna(col)) {
            return undefined;
        }
        return data.meta.order[1] === 'asc' ? 'ascending' : 'descending';
    };
    const changePage = (page: number | string) => {
        let goPage = GLOBAL_CONSTANTS.ZERO;
        if ('siguiente' === page) {
            if (data.meta.page < data.meta.total_pages) {
                goPage = data.meta.page + PAGINATION.DEFAULT_PAGE;
            } else {
                return;
            }
        }
        if ('anterior' === page) {
            if (PAGINATION.DEFAULT_PAGE < data.meta.page) {
                goPage = data.meta.page - PAGINATION.DEFAULT_PAGE;
            } else {
                return;
            }
        }

        data.meta.page = goPage;

        refreshData();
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

    //Detectar cambios en itemSelected y crear clase para linea de la tabla
    // Mobile first: en un contenedor angosto cada fila es una tarjeta con «columna: valor»
    const ANCHO_TARJETAS = 672;
    const caja = ref<HTMLElement | null>(null);
    const tarjetas = ref(false);
    let observador: ResizeObserver | null = null;
    onMounted(() => {
        // Sin ResizeObserver (p. ej. jsdom) queda como tabla
        if (caja.value && typeof ResizeObserver !== 'undefined') {
            observador = new ResizeObserver(([entrada]) => {
                tarjetas.value = (entrada?.contentRect.width ?? ANCHO_TARJETAS) < ANCHO_TARJETAS;
            });
            observador.observe(caja.value);
        }
    });
    onUnmounted(() => observador?.disconnect());
    // La primera columna (el nombre) encabeza la tarjeta: no necesita etiqueta
    const TITULO_TARJETA = 'text-base font-semibold text-gray-900 dark:text-white';
    const esTituloTarjeta = (col: Columna, i: number): boolean => i === 0 && col !== 'acciones';
    const titulo = (col: unknown): string =>
        typeof col === 'string' ? col : String((col as { title?: string } | null)?.title ?? '');

    // Con pocas filas y sin búsqueda, la barra y la paginación solo estorban
    const hayBarra = computed(
        () =>
            (props.showPerPage || props.showExportExcel || props.showSearch) &&
            (dataInputValue.value.length > PAGINATION.MIN_FILAS_BARRA || data.meta.filter !== ''),
    );

    const classLineTable = (item: any): string => {
        if (itemSelected.value?.fieldCompare !== undefined && itemSelected.value.id === item.id) {
            return 'bg-brand-100 border border-brand dark:bg-brand-700 dark:border-brand-600 transition-colors';
        }
        return 'bg-white border-b border-gray-100 dark:bg-[#0a0a0a] dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-900/50 transition-colors';
    };
</script>

<template>
    <div class="flex flex-col space-y-4">
        <slot name="buttons"></slot>
        <div
            v-if="hayBarra"
            class="flex items-center justify-between flex-wrap gap-4 bg-white dark:bg-[#0a0a0a] p-4 rounded-2xl shadow-xs border border-gray-100 dark:border-gray-800">
            <dropDown
                v-if="showPerPage"
                key="per_page"
                v-model="data.meta.per_page"
                title="Mostrar"
                from="per_page"
                :list="showPerPages" />

            <!-- Los datos ya están aquí: se filtra mientras se escribe -->
            <div v-if="showSearch" class="relative w-full md:w-auto">
                <input
                    :id="id + '_table-search-users'"
                    v-model="data.meta.filter"
                    type="text"
                    :class="[
                        'block w-full md:w-80 p-3 pl-4 text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded-xl focus:ring-2 focus:ring-brand focus:border-brand dark:bg-gray-900 dark:border-gray-800 dark:placeholder-gray-500 dark:text-white',
                        data.meta.filter ? 'pr-20' : 'pr-11',
                    ]"
                    placeholder="Buscar..."
                    aria-label="Buscar en la tabla"
                    @input="setFilter" />
                <div class="absolute inset-y-0 right-0 flex items-center gap-0.5 pr-1.5">
                    <button
                        v-if="data.meta.filter"
                        type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-950/20 transition-colors"
                        title="Limpiar búsqueda"
                        aria-label="Limpiar búsqueda"
                        @click="clearFiler">
                        <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
                    </button>
                    <button
                        type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-200 dark:hover:text-white dark:hover:bg-gray-800 transition-colors"
                        title="Buscar (Enter)"
                        aria-label="Buscar"
                        @click="setFilter">
                        <i class="bi bi-search text-sm" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
        <div v-if="tarjetas && data.meta.total > 1" class="flex items-center gap-2">
            <label :for="id + '_orden'" class="shrink-0 text-sm text-gray-600 dark:text-gray-300">Ordenar por</label>
            <select
                :id="id + '_orden'"
                :value="data.meta.order[0]"
                class="min-h-11 min-w-0 flex-1 rounded-xl border border-gray-200 bg-white px-3 text-base text-gray-900 focus:border-brand focus:ring-2 focus:ring-brand dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                @change="elegirOrden">
                <option value="">Orden original</option>
                <option
                    v-for="col in data.columns.filter(c => c !== 'acciones')"
                    :key="claveColumna(col)"
                    :value="claveColumna(col)">
                    {{ titulo(col) }}
                </option>
            </select>
            <button
                v-if="data.meta.order[0] !== ''"
                type="button"
                data-invertir
                class="flex min-h-11 min-w-11 items-center justify-center rounded-xl border border-gray-200 bg-white text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-200"
                :aria-label="
                    data.meta.order[1] === 'asc'
                        ? 'Orden ascendente. Cambiar a descendente'
                        : 'Orden descendente. Cambiar a ascendente'
                "
                @click="invertirOrden">
                <i
                    class="bi text-lg"
                    :class="data.meta.order[1] === 'asc' ? 'bi-sort-down-alt' : 'bi-sort-down'"
                    aria-hidden="true"></i>
            </button>
        </div>
        <div
            ref="caja"
            tabindex="0"
            role="region"
            :aria-label="tablaTitle || 'Tabla de datos'"
            class="relative isolate overflow-auto rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-[#0a0a0a] w-full">
            <table
                class="w-full text-sm text-left rtl:text-right text-gray-500 dark:text-gray-400"
                :class="tarjetas ? 'block' : 'table-auto'">
                <caption
                    v-if="tablaTitle !== ''"
                    :class="tarjetas ? 'block' : ''"
                    class="px-4 py-3 text-base font-bold text-left text-gray-900 bg-white dark:text-white dark:bg-[#0a0a0a] border-b border-gray-100 dark:border-gray-800">
                    <div class="flex justify-between items-center w-full">
                        <div class="flex items-center gap-2">
                            <div class="w-1 h-6 bg-brand rounded-full"></div>
                            {{ tablaTitle }}
                        </div>
                        <div>
                            <loader v-if="loadingData" key="loadingData"></loader>
                        </div>
                    </div>
                </caption>
                <thead
                    v-if="!tarjetas"
                    class="text-xs uppercase bg-gray-50 dark:bg-gray-900 text-gray-700 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th
                            v-for="(cols, index) in colspan"
                            :key="index + '_colspan'"
                            scope="colspan"
                            class="py-3 px-4 text-center font-bold tracking-wider"
                            :colspan="cols.colspan">
                            <div class="flex justify-center">
                                {{ cols.title }}
                            </div>
                        </th>
                    </tr>
                </thead>
                <thead
                    v-if="!tarjetas"
                    class="sticky top-0 z-20 text-xs text-gray-600 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
                    <tr>
                        <th
                            v-for="(col, index) in data.columns"
                            :key="index + '_col'"
                            :class="[
                                smallLine ? 'py-2 px-3' : 'py-3 px-4',
                                'font-semibold',
                                col === 'acciones' ? 'sticky right-0 bg-gray-50 dark:bg-gray-900' : '',
                            ]"
                            :aria-sort="sentidoOrden(col)"
                            scope="col">
                            <template v-if="col === 'acciones'">Acciones</template>
                            <button
                                v-else
                                type="button"
                                class="group flex items-center gap-2 text-left font-semibold cursor-pointer select-none hover:text-gray-900 dark:hover:text-white"
                                title="Ordenar por esta columna"
                                @click="setOrder(col)">
                                {{ titulo(col) }}
                                <span
                                    class="flex flex-col transition-opacity group-hover:opacity-100"
                                    :class="sentidoOrden(col) ? 'opacity-100' : 'opacity-30'"
                                    aria-hidden="true">
                                    <i
                                        class="bi bi-caret-up-fill text-[0.5rem] leading-none"
                                        :class="sentidoOrden(col) === 'ascending' ? 'text-brand' : ''"></i>
                                    <i
                                        class="bi bi-caret-down-fill text-[0.5rem] leading-none"
                                        :class="sentidoOrden(col) === 'descending' ? 'text-brand' : ''"></i>
                                </span>
                            </button>
                        </th>
                    </tr>
                </thead>
                <tbody :class="tarjetas ? 'block' : ''">
                    <tr v-if="data.data.length === 0" class="text-center" :class="tarjetas ? 'block' : ''">
                        <td :colspan="data.columns.length" class="py-12" :class="tarjetas ? 'block' : ''">
                            <div class="flex flex-col items-center justify-center text-gray-400 dark:text-gray-600">
                                <i class="bi bi-inbox text-4xl mb-2 opacity-50" aria-hidden="true"></i>
                                <span class="text-base font-medium" v-html="msg"></span>
                            </div>
                        </td>
                    </tr>
                    <tr
                        v-for="(row, index) in data.data"
                        :key="index + '_row'"
                        :class="[
                            classLineTable(row),
                            tarjetas ? 'block px-4 py-3 border-b border-gray-100 dark:border-gray-800' : '',
                        ]">
                        <td
                            v-for="(col, key) in data.columns"
                            :key="key + '_col'"
                            :class="
                                tarjetas
                                    ? [
                                          'flex items-start gap-4 py-1.5 text-right',
                                          col === 'acciones' ? 'justify-end pt-3' : 'justify-between',
                                          esTituloTarjeta(col, key) ? TITULO_TARJETA : '',
                                      ]
                                    : [
                                          smallLine ? 'py-2 px-3' : 'py-3 px-4',
                                          col === 'acciones' ? 'sticky right-0 bg-white dark:bg-[#0a0a0a]' : '',
                                      ]
                            ">
                            <span
                                v-if="tarjetas && col !== 'acciones' && !esTituloTarjeta(col, key)"
                                class="shrink-0 text-left text-sm text-gray-600 dark:text-gray-300">
                                {{ titulo(col) }}
                            </span>
                            <div v-if="col === 'acciones'" class="flex justify-end gap-2" v-html="row[key]"></div>
                            <div v-else>
                                {{ typeof col === 'string' ? row[key] : row[col.field] }}
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav
            v-if="data.meta.total > 0"
            aria-label="Páginas de la tabla"
            class="flex flex-col md:flex-row justify-between items-center w-full px-2 gap-4">
            <span
                class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400 bg-white dark:bg-[#0a0a0a] px-4 py-2 rounded-xl shadow-xs border border-gray-100 dark:border-gray-800">
                Mostrando
                <span class="font-bold text-gray-900 dark:text-white">{{ data.meta.from }} al {{ data.meta.to }}</span>
                de
                <span class="font-bold text-gray-900 dark:text-white">
                    {{ data.meta.total }}
                </span>
                Resultados
            </span>

            <ul
                v-if="data.meta.total_pages > 1"
                class="inline-flex flex-wrap justify-center items-center -space-x-px rtl:space-x-reverse text-sm bg-white dark:bg-[#0a0a0a] rounded-xl shadow-xs border border-gray-100 dark:border-gray-800 p-1">
                <li>
                    <a
                        class="flex items-center justify-center px-3 py-2 leading-tight rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 transition-colors"
                        aria-label="Página anterior"
                        :class="1 == data.meta.page ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'"
                        @click="changePage('anterior')">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </a>
                </li>
                <li v-if="(getLimitPages[0] ?? 1) > 1">
                    <a
                        class="flex items-center justify-center w-8 h-8 mx-0.5 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 cursor-pointer"
                        @click="changePage(1)">
                        1
                    </a>
                </li>

                <li v-if="(getLimitPages[0] ?? 1) > 1">
                    <a class="flex items-center justify-center px-2 h-8 text-gray-400 cursor-not-allowed">...</a>
                </li>

                <li v-for="(page, index) in getLimitPages" :key="index + '_page'">
                    <a
                        v-if="data.meta.page == page"
                        class="flex items-center justify-center w-8 h-8 mx-0.5 text-black bg-brand font-bold rounded-lg shadow-xs cursor-pointer"
                        aria-current="page"
                        @click="changePage(page)">
                        {{ page }}
                    </a>
                    <a
                        v-else
                        class="flex items-center justify-center w-8 h-8 mx-0.5 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 cursor-pointer"
                        @click="changePage(page)">
                        {{ page }}
                    </a>
                </li>

                <li v-if="data.meta.page < data.meta.total_pages">
                    <a class="flex items-center justify-center px-2 h-8 text-gray-400 cursor-not-allowed">...</a>
                </li>
                <li
                    v-if="
                        data.meta.page < data.meta.total_pages &&
                        getLimitPages[getLimitPages.length - 1] != data.meta.total_pages
                    ">
                    <a
                        class="flex items-center justify-center w-8 h-8 mx-0.5 rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 cursor-pointer"
                        @click="changePage(data.meta.total_pages)">
                        {{ data.meta.total_pages }}
                    </a>
                </li>

                <li>
                    <a
                        class="flex items-center justify-center px-3 py-2 leading-tight rounded-lg text-gray-500 hover:text-gray-900 hover:bg-gray-100 dark:text-gray-400 dark:hover:text-white dark:hover:bg-gray-800 transition-colors"
                        aria-label="Página siguiente"
                        :class="
                            data.meta.total_pages <= data.meta.page || data.meta.total_pages == undefined
                                ? 'cursor-not-allowed opacity-50'
                                : 'cursor-pointer'
                        "
                        @click="changePage('siguiente')">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</template>

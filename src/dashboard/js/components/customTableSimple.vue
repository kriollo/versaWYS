<docs lang="JSDoc">
/**
    * @preserve
    * @typedef {Object} Props
    * @property {String} id - Id de la tabla
    * @property {String} tablaTitle - Titulo de la tabla
    * @property {Array} columns - Columnas de la tabla
    * @property {Array} dataInput - Datos de la tabla
    * @property {String} fieldOrder - Campo de orden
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
    type Columna = string | { field: string; title: string };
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
        fieldOrder,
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
    const fieldOrderValue = computed(() => fieldOrder.value ?? 'id');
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
            order: string[];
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
            order: [`${fieldOrderValue.value}`, 'asc'],
        },
    });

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
    const setOrder = (field: string, order: string) => {
        data.meta.page = PAGINATION.DEFAULT_PAGE;

        const newOrder = data.meta.order[PAGINATION.ARRAY_FIRST_INDEX] !== field ? 'asc' : order;

        data.meta.order = [field, newOrder];
        refreshData();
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
                            scope="col">
                            {{ col === 'acciones' ? 'Acciones' : titulo(col) }}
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

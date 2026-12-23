import { GLOBAL_CONSTANTS } from '@/dashboard/js/constants';

// SheetJS desde pnpm (CDN oficial: en npm «xlsx» quedó en 0.18.5). Las codificaciones de los .xls antiguos no
// Vienen en xlsx.mjs: se cargan aparte, como las traía el build «full» que se usaba antes.
// Pesa ~420 KB comprimida y todas las tablas importan este archivo: se descarga recién al leer o exportar.
const cargar = async () => {
    const [xlsx, cptable] = await Promise.all([import('xlsx'), import('xlsx/dist/cpexcel.full')]);
    xlsx.set_cptable(cptable);
    return xlsx;
};

/**
 * @preserve
 * Retrieves the names of all sheets in the Excel file.
 * @param {File} file - The Excel file to read.
 * @returns {Promise<string[]>} - A promise that resolves to an array of sheet names.
 */
export const getSheetNames = async (file: File): Promise<string[]> => {
    const { read } = await cargar();
    const f = await file.arrayBuffer();
    const w = new Uint8Array(f);

    const workbook = await read(w, { type: 'array' });

    return workbook.SheetNames;
};

/**
 * @preserve
 * Reads an XLSX file and returns the data from the specified sheet.
 * @param {File} file - The XLSX file to read.
 * @param {number} [hoja=0] - The index of the sheet to read (default is 0).
 * @returns { Promise<Array> } - A promise that resolves to an array of arrays, where each array represents a row of the sheet.
 */
export const readXlsx = async (file: File, hoja: number = GLOBAL_CONSTANTS.ZERO): Promise<{}[]> => {
    const { read, utils } = await cargar();
    const f = await file.arrayBuffer();
    const w = new Uint8Array(f);

    const workbook = await read(w, { type: 'array' });

    const nombre = workbook.SheetNames[hoja];
    const sheet = nombre === undefined ? undefined : workbook.Sheets[nombre];
    if (sheet === undefined) {
        return [];
    }

    return utils.sheet_to_json(sheet, { header: 1 });
};

/**
 * @preserve
 * Creates an XLSX file from JSON data.
 * @param {Array} data - The JSON data to be converted to XLSX.
 * @param {string} [sheetName='Sheet1'] - The name of the sheet in the XLSX file.
 * @returns {Promise<void>} - A promise that resolves when the XLSX file is created.
 */
export const createXlsxFromJson = async (data: {}[], sheetName: string = 'Sheet1'): Promise<void> => {
    const { utils, writeFile } = await cargar();
    const wb = utils.book_new();
    const ws = await utils.json_to_sheet(data);
    await utils.book_append_sheet(wb, ws, sheetName);
    await writeFile(wb, `${sheetName}.xlsx`);
};

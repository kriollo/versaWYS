import Swal from 'sweetalert2';

/**
 * El Swal del panel: sweetalert2 con su tema oscuro integrado. Reemplaza la hoja @sweetalert2/theme-dark (deprecada,
 * se cargaba a mano desde public/vendor). Importar siempre desde aquí, no desde 'sweetalert2'.
 */
export default Swal.mixin({ theme: 'dark' });

// Copia a public/vendor lo que se carga directo desde Twig (<link>/<script>), que no pasa por versacompiler:
// así la versión la maneja pnpm y producción no necesita node_modules. Corre en cada «pnpm install» (postinstall).
// public/vendor no se versiona: lo regeneran este script y versacompiler --prod (también en el despliegue).
import { cpSync, rmSync } from 'node:fs';

const copias = [
    // [origen en node_modules, destino en public/vendor]
    ['bootstrap-icons/font/bootstrap-icons.min.css', 'bootstrap-icons/bootstrap-icons.min.css'],
    ['bootstrap-icons/font/fonts', 'bootstrap-icons/fonts'],
    // Solo el JS: el CSS de Flowbite es una adaptación propia a Tailwind 4 (public/css/flowbite.min.css)
    ['flowbite/dist/flowbite.min.js', 'flowbite/flowbite.min.js'],
];

for (const [origen, destino] of copias) {
    const hacia = new URL(`../public/vendor/${destino}`, import.meta.url);
    rmSync(hacia, { recursive: true, force: true });
    cpSync(new URL(`../node_modules/${origen}`, import.meta.url), hacia, { recursive: true });
}
console.log(`public/vendor: ${copias.length} copias desde node_modules`);

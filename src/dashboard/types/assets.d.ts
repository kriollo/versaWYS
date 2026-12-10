// Imports de assets que resuelve versacompiler (static-assets): sin bundler, cada uno se copia a public/ junto a un
// módulo <archivo>.js. El .css inyecta su <link> una sola vez; todos exportan la URL absoluta del archivo.
// Los .json no necesitan declaración: TypeScript los tipa con su contenido.
declare module '*.css' {
    const href: string;
    export default href;
}
declare module '*.png' {
    const url: string;
    export default url;
}
declare module '*.jpg' {
    const url: string;
    export default url;
}
declare module '*.jpeg' {
    const url: string;
    export default url;
}
declare module '*.gif' {
    const url: string;
    export default url;
}
declare module '*.svg' {
    const url: string;
    export default url;
}
declare module '*.webp' {
    const url: string;
    export default url;
}
declare module '*.avif' {
    const url: string;
    export default url;
}
declare module '*.ico' {
    const url: string;
    export default url;
}
declare module '*.bmp' {
    const url: string;
    export default url;
}

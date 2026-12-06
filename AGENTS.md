# AGENTS.md — versaWYS

Contexto por-repo para agentes (Hermes/OpenCode/Claude). Creado 2026-12-06 desde inspección real (composer.json, package.json, estructura). Si algo acá no calza con el código, manda el código. Convenciones: skill `versa-stack`.

## Stack real

- **Framework/template base versaWYS-PHP** del que derivan las apps (STORE, Todo, WYSDTE…): PHP >=8.4, Twig, `versaorm/versaorm-php`, `versawys/kernel`. Frontend Vue 3 + Tailwind (pnpm workspace). Skills locales en `.agents/skills/` y lock en `skills-lock.json`.
- Estructura estándar: `index.php`, `app/`, `configs/`, `public/`, `src/`, `documentacion/`.
- Cambios acá se propagan a apps derivadas: compatibilidad y no romper defaults del template.

## Comandos (scripts reales)

- PHP: `composer test` · `composer check` · `composer fix` · `composer mago:lint` / `mago:fmt` · `composer rector:check`.
- JS: `pnpm run compile` · `pnpm run lint` · `pnpm run format:check`. Scripts `watch`/`compileDev` para desarrollo.
- Lint JS: oxlint (`.oxlintrc.json`); PHP: mago (`mago.toml`).

## Reglas de trabajo

- Lo que sea núcleo transversal pertenece a `versawys-kernel`; lo que sea de la app/template, acá. Al dudar, revisar cómo lo resuelven las apps derivadas.
- Gramática global: skill `pro-coding` (toplevel verificado, árbol limpio o parar, tests reales).

## Verificación

```bash
composer test
~/.hermes/skills/software-development/pro-coding/scripts/repo_check.sh . --run
```

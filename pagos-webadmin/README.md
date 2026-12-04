# pagos-webadmin

Panel Angular 22 del portal de pagos multiempresa. Zoneless, signals, SCSS y Angular Material M3. El backend es `pagos-backend`.

Estado: fase 8 del plan, con esqueleto, tema, sesión, ingreso, registro y shell. Tablero, cobros, pasarelas y ajustes son placeholders hasta las fases siguientes.

## Levantar en local

Requiere Node 22.22 o superior, por ejemplo 24 con nvm.

```fish
cd /home/cristopher/Documentos/Proyectos/pagos-webadmin
npm install
```

API de desarrollo en `http://localhost:8000` con la base `pagos`:

```fish
docker compose -f /home/cristopher/Docker/dev/compose.yml up -d mysql
cd /home/cristopher/Documentos/Proyectos/pagos-backend
scripts/dev.sh servir
```

Panel en `http://localhost:4200`:

```fish
npm start
```

El `CORS_ORIGINS` del `.env` del backend debe incluir `http://localhost:4200`.

## Configuración e2e

Para pruebas de extremo a extremo el panel usa la API simulada del backend en `http://127.0.0.1:8001` con la base `pagos_e2e`, que `dev.sh e2e` recrea en cada arranque. El panel se sirve en el puerto 4300, el que permite el CORS de ese comando.

```fish
cd /home/cristopher/Documentos/Proyectos/pagos-backend
scripts/dev.sh e2e
```

```fish
cd /home/cristopher/Documentos/Proyectos/pagos-webadmin
npm run start:e2e
```

Abrir `http://localhost:4300`, no `127.0.0.1`, porque el CORS compara el origen exacto.

## Build

```fish
npm run build
```

La URL de la API de producción está en `src/environments/environment.ts` y hay que cambiarla antes de desplegar. Los entornos son `environment.ts` para producción, `environment.development.ts` para `ng serve` y `environment.e2e.ts` para la configuración `e2e`.

## Estructura

```
src/environments/       apiUrl y scriptsPermitidos por entorno
src/styles/             _tokens, _tema (Material M3), _base (.page-width) y _formularios
src/app/core/
  modelos/              tipos del contrato de la API
  servicios/auth.ts     sesión, renovación y avisos
  interceptores/auth.ts token en la API, salvo en /publico/
  guards/auth.ts        authGuard, invitadoGuard y adminGuard
  utils/                errores, montos e iniciales
src/app/layout/
  shell/                menú lateral en escritorio y barra inferior en móvil
  acceso/               marco de ingreso y registro
src/app/compartido/     icono (SVG propio) y aviso
src/app/paginas/        ingreso, registro y pendiente (placeholder)
```

## Convenciones

- Marco de página con `.page-width`: `min(100% - 48px, 1390px)` en escritorio y `calc(100% - 32px)` en 900px o menos.
- Componentes standalone, OnPush, `inject()`, signals y `@if` o `@for`.
- La sesión vive en `localStorage` con la clave `pagos.sesion`.
- Los montos viajan en céntimos enteros. `core/utils/montos.ts` convierte el texto del usuario y da formato.

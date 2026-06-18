# PRD — Plataforma Generadora de Formularios Dinámicos

| Atributo       | Valor                                                       |
| -------------- | ----------------------------------------------------------- |
| Documento      | Product Requirements Document (PRD)                         |
| Producto       | Dynamic Forms Builder (generador de formularios dinámicos)  |
| Versión        | 1.0                                                         |
| Estado         | Borrador para aprobación                                    |
| Fecha          | 2026-06-18                                                  |
| Autor          | Producto / Arquitectura                                     |
| Stack objetivo | Laravel + FilamentPHP + Livewire + MariaDB                  |

---

## Tabla de contenidos

1. [Resumen Ejecutivo](#1-resumen-ejecutivo)
2. [Perfiles de Usuario (User Personas)](#2-perfiles-de-usuario-user-personas)
3. [Historias de Usuario (User Stories)](#3-historias-de-usuario-user-stories)
4. [Requisitos Funcionales](#4-requisitos-funcionales)
5. [Requisitos No Funcionales](#5-requisitos-no-funcionales)
6. [Recomendación del Stack Tecnológico](#6-recomendación-del-stack-tecnológico)
7. [Modelo de Datos (alto nivel)](#7-modelo-de-datos-alto-nivel)
8. [Arquitectura de Alto Nivel](#8-arquitectura-de-alto-nivel)
9. [Roadmap y Entregables por Fase](#9-roadmap-y-entregables-por-fase)
10. [Riesgos, Supuestos y Fuera de Alcance](#10-riesgos-supuestos-y-fuera-de-alcance)

---

## 1. Resumen Ejecutivo

### 1.1 Visión del producto

Construir una plataforma SaaS que permita a cualquier usuario —sin conocimientos técnicos— **diseñar formularios personalizados, publicarlos mediante un enlace público y recopilar respuestas** que se gestionan desde un panel administrativo privado. El producto se posiciona como una alternativa ligera y autogestionable a herramientas como Google Forms o Typeform, con la particularidad de ser **autohosteable y construido sobre stack Laravel**, lo que garantiza control total sobre los datos y personalización profunda.

El valor diferencial se apoya en tres pilares:

- **Constructor visual simple pero potente**: el creador arma el formulario arrastrando y configurando campos, sin escribir código.
- **Recopilación sin fricción**: el encuestado accede por una URL única, responde y finaliza sin registro previo.
- **Gestión eficiente de leads**: el creador visualiza respuestas en tiempo real y exporta a Excel por formulario para integrar con su CRM o pipeline comercial.

### 1.2 Objetivos del producto

| #   | Objetivo                                                                 | Métrica de éxito (KPI)                                                          |
| --- | ------------------------------------------------------------------------ | ------------------------------------------------------------------------------- |
| O1  | Permitir que un creador diseñe y publique un formulario en pocos minutos | Tiempo medio de creación y publicación de un formulario funcional: < 10 min     |
| O2  | Maximizar la tasa de finalización de formularios por parte de encuestados | Tasa de completitud (respuestas finalizadas / inicios): > 70%                   |
| O3  | Garantizar disponibilidad y respuesta fluida del formulario público       | Latencia de carga del formulario público: < 1.5 s (P95)                          |
| O4  | Proveer exportación confiable de datos por formulario                     | 100% de exportaciones Excel íntegras y consistentes con las respuestas almacenadas |
| O5  | Asegurar aislamiento de datos entre creadores                             | 0 fugas de datos cross-tenant; cada creador solo accede a sus formularios       |

### 1.3 Métricas de éxito del producto

- **Adopción**: número de creadores activos y formularios publicados por creador.
- **Engagement**: respuestas recibidas por formulario y tasa de rebote en el formulario público.
- **Confiabilidad**: disponibilidad del servicio (objetivo 99.5% en fase MVP), tasa de error en exportaciones.
- **Satisfacción**: NPS post-MVP; tiempo de soporte medio.

---

## 2. Perfiles de Usuario (User Personas)

### 2.1 Persona A — "El Creador"

| Atributo            | Descripción                                                                                       |
| ------------------- | ------------------------------------------------------------------------------------------------- |
| Nombre              | Mariana                                                                                           |
| Rol                 | Responsable de marketing / ventas / operaciones                                                   |
| Contexto            | Necesita recopilar leads, inscripciones, encuestas de satisfacción o datos de eventos.            |
| Objetivos           | Crear formularios rápido, compartirlos por un enlace y obtener las respuestas ordenadas y exportables. |
| Frustraciones       | Las herramientas existentes son costosas, limitadas o no le permiten exportar los datos fácilmente. |
| Habilidades técnicas| Intermedias: maneja paneles web pero no es desarrolladora.                                        |
| Dispositivo principal| Desktop (creación) + mobile (revisión de respuestas en vivo)                                     |

**Necesidades clave:** interfaz visual de construcción, panel privado de gestión, visualización en tiempo real, exportación a Excel.

### 2.2 Persona B — "El Encuestado"

| Atributo            | Descripción                                                                                       |
| ------------------- | ------------------------------------------------------------------------------------------------- |
| Nombre              | Diego                                                                                             |
| Rol                 | Persona que recibe un enlace y responde el formulario                                             |
| Contexto            | Accede desde un enlace compartido por email, WhatsApp o redes sociales.                           |
| Objetivos           | Completar el formulario de forma rápida, clara y sin errores.                                     |
| Frustraciones       | Formularios lentos, confusos, que no funcionan en móvil o que le piden crear una cuenta.          |
| Habilidades técnicas| Básicas: usuario final no técnico.                                                                |
| Dispositivo principal| Mobile (mayoría de respuestas se completan desde smartphone)                                     |

**Necesidades clave:** URL pública sin registro, UI responsive, validación clara de campos, confirmación de envío.

---

## 3. Historias de Usuario (User Stories)

Las historias se agrupan por **Épica** y se etiquetan con prioridad: **MVP** (imprescindible para el lanzamiento), **V1.1** (alta prioridad post-MVP), **V2** (futuro).

### Épica 1 — Autenticación y cuentas de creador

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-01 | MVP       | Como creador, quiero registrarme con email y contraseña para tener una cuenta privada.                       |
| US-02 | MVP       | Como creador, quiero iniciar sesión y cerrar sesión para acceder de forma segura a mi panel.                 |
| US-03 | V1.1      | Como creador, quiero restablecer mi contraseña por email para recuperar el acceso si la olvido.              |
| US-04 | V1.1      | Como creador, quiero verificar mi email para asegurar la propiedad de la cuenta.                             |
| US-05 | V2        | Como creador, quiero iniciar sesión con Google/Microsoft para agilizar el acceso.                            |

### Épica 2 — Constructor visual de formularios

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-10 | MVP       | Como creador, quiero crear un nuevo formulario con título y descripción para empezar a configurarlo.         |
| US-11 | MVP       | Como creador, quiero añadir campos de distintos tipos (texto, email, número, área de texto, selección única, selección múltiple, fecha, archivo) para recopilar distintos datos. |
| US-12 | MVP       | Como creador, quiero marcar campos como obligatorios para asegurar la información crítica.                   |
| US-13 | MVP       | Como creador, quiero reordenar, editar y eliminar campos para ajustar la estructura del formulario.          |
| US-14 | MVP       | Como creador, quiero definir etiquetas, textos de ayuda y placeholders para guiar al encuestado.            |
| US-15 | V1.1      | Como creador, quiero definir reglas de validación (longitud mín/máx, rango numérico, patrón) para mejorar la calidad de los datos. |
| US-16 | V1.1      | Como creador, quiero previsualizar el formulario mientras lo construyo para ver cómo lo verá el encuestado.  |
| US-17 | V2        | Como creador, quiero aplicar lógica condicional (mostrar/ocultar campos según respuestas) para formularios avanzados. |
| US-18 | V2        | Como creador, quiero personalizar el diseño (colores, logo) para alinearlo con mi marca.                     |

### Épica 3 — Publicación y enlaces públicos

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-20 | MVP       | Como creador, quiero publicar un formulario y obtener una URL pública única para compartirla.                |
| US-21 | MVP       | Como creador, quiero despublicar/pausar un formulario para dejar de recibir respuestas sin borrarlo.         |
| US-22 | V1.1      | Como creador, quiero definir fecha de apertura y cierre del formulario para acotar el período de recolección. |
| US-23 | V1.1      | Como creador, quiero limitar el número máximo de respuestas para cerrar automáticamente al alcanzar un cupo. |
| US-24 | V2        | Como creador, quiero configurar el formulario como de respuesta única por encuestado (por cookie/IP) para evitar duplicados. |

### Épica 4 — Panel administrativo del creador

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-30 | MVP       | Como creador, quiero ver un listado de mis formularios con su estado y cantidad de respuestas para gestionarlos. |
| US-31 | MVP       | Como creador, quiero duplicar un formulario existente para reutilizar su estructura.                         |
| US-32 | MVP       | Como creador, quiero eliminar un formulario y todas sus respuestas cuando ya no lo necesite.                 |
| US-33 | V1.1      | Como creador, quiero buscar y filtrar mis formularios por nombre o estado para encontrarlos rápido.          |

### Épica 5 — Respuestas y visualización en tiempo real

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-40 | MVP       | Como creador, quiero ver las respuestas de un formulario en una tabla paginada para revisar los datos.       |
| US-41 | MVP       | Como creador, quiero ver las respuestas llegar en tiempo real sin recargar la página para monitorizar campañas en vivo. |
| US-42 | MVP       | Como creador, quiero ver el detalle de una respuesta individual para analizarla.                             |
| US-43 | V1.1      | Como creador, quiero ver métricas básicas (total de respuestas, tasa de finalización, por campo) para evaluar el rendimiento. |
| US-44 | V1.1      | Como creador, quiero eliminar una respuesta individual para limpiar datos erróneos.                          |

### Épica 6 — Exportación de datos

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-50 | MVP       | Como creador, quiero exportar todas las respuestas de un formulario a un archivo Excel (.xlsx) para usarlas fuera del sistema. |
| US-51 | V1.1      | Como creador, quiero exportar un subconjunto de respuestas (por rango de fechas) para análisis parciales.     |
| US-52 | V2        | Como creador, quiero exportar a CSV además de Excel para integraciones técnicas.                             |

### Épica 7 — Experiencia del encuestado

| ID    | Prioridad | Historia de usuario                                                                                          |
| ----- | --------- | ------------------------------------------------------------------------------------------------------------ |
| US-60 | MVP       | Como encuestado, quiero abrir el formulario desde una URL pública sin registrarme para responder directamente. |
| US-61 | MVP       | Como encuestado, quiero que el formulario se vea y funcione bien en mi móvil para responder cómodamente.     |
| US-62 | MVP       | Como encuestado, quiero recibir validación clara de los campos obligatorios o con formato incorrecto para corregir antes de enviar. |
| US-63 | MVP       | Como encuestado, quiero ver una confirmación de envío exitoso para saber que mi respuesta se registró.       |
| US-64 | V1.1      | Como encuestado, quiero ver un mensaje personalizado de cierre cuando el formulario ya no está disponible.    |

---

## 4. Requisitos Funcionales

### 4.1 Autenticación y gestión de cuentas

- **RF-01**: Registro de creador con email único y contraseña (cumpliendo política de complejidad).
- **RF-02**: Inicio de sesión con email + contraseña.
- **RF-03**: Cierre de sesión.
- **RF-04**: Protección de rutas autenticadas (middleware); redirección a login si no hay sesión.
- **RF-05**: Cada creador solo puede acceder a sus propios formularios y respuestas (scope por `user_id`).
- **RF-06** (V1.1): Recuperación de contraseña vía enlace firmado por email.
- **RF-07** (V1.1): Verificación de email.

### 4.2 Constructor de formularios

- **RF-10**: Creación de formulario con título, descripción y estado (borrador / publicado / pausado / cerrado).
- **RF-11**: Tipos de campo soportados en MVP:
  - Texto corto
  - Área de texto
  - Email
  - Número
  - Selección única (radio)
  - Selección múltiple (checkbox)
  - Lista desplegable (select)
  - Fecha
- **RF-12** (V1.1): Subida de archivo (con validación de tipo y tamaño).
- **RF-13**: Cada campo tiene: etiqueta, clave/identificador interno, texto de ayuda, flag de obligatorio, orden.
- **RF-14**: Reordenamiento de campos (orden persistente).
- **RF-15**: Edición y eliminación de campos.
- **RF-16**: Guardado automático o explícito del formulario.
- **RF-17** (V1.1): Previsualización del formulario.
- **RF-18** (V2): Lógica condicional entre campos.

### 4.3 Publicación y enlaces públicos

- **RF-20**: Generación de URL pública única por formulario (slug + identificador no enumerable).
- **RF-21**: El formulario público es accesible sin autenticación.
- **RF-22**: Control de estado: solo los formularios `publicado` aceptan respuestas.
- **RF-23**: Pausa/cierre del formulario para dejar de recibir respuestas conservando las existentes.
- **RF-24** (V1.1): Ventana de vigencia por fechas (apertura/cierre).
- **RF-25** (V1.1): Cupo máximo de respuestas.

### 4.4 Recopilación de respuestas

- **RF-30**: Recepción de respuestas desde el formulario público (POST).
- **RF-31**: Validación server-side de cada campo según su tipo y configuración.
- **RF-32**: Validación client-side (Livewire) para feedback inmediato.
- **RF-33**: Persistencia de cada respuesta asociada al formulario y con marca temporal.
- **RF-34**: Respuesta de confirmación al encuestado tras envío exitoso.
- **RF-35**: Rechazo de envíos a formularios no publicados.

### 4.5 Panel administrativo (back office)

- **RF-40**: Dashboard con listado de formularios del creador (nombre, estado, # respuestas, fecha).
- **RF-41**: Vista de detalle por formulario con respuestas en tabla paginada.
- **RF-42**: Acciones por formulario: editar, duplicar, pausar, reanudar, cerrar, eliminar.
- **RF-43**: Vista de detalle de respuesta individual.
- **RF-44** (V1.1): Búsqueda y filtros (nombre, estado, rango de fechas).
- **RF-45** (V1.1): Eliminación de respuesta individual.

### 4.6 Visualización en tiempo real

- **RF-50**: Actualización automática del listado de respuestas sin recarga manual (Livewire polling o eventos en tiempo real).
- **RF-51**: Indicador de conteo de respuestas actualizado en vivo.
- **RF-52** (V1.1): Notificación visual al recibir una nueva respuesta mientras el creador tiene la vista abierta.

### 4.7 Exportación a Excel

- **RF-60**: Exportación de todas las respuestas de un formulario a archivo `.xlsx`.
- **RF-61**: Una columna por campo del formulario, más columnas de metadata (fecha de envío, identificador).
- **RF-62**: La exportación respeta el orden de campos del formulario.
- **RF-63** (V1.1): Exportación filtrada por rango de fechas.
- **RF-64** (V2): Exportación a CSV.

---

## 5. Requisitos No Funcionales

### 5.1 Rendimiento

- **RNF-01**: El formulario público debe cargar en < 1.5 s (P95) en conexión 4G.
- **RNF-02**: El panel administrativo debe responder a interacciones en < 500 ms (P95).
- **RNF-03**: La exportación a Excel de hasta 10.000 respuestas debe completarse en < 10 s.
- **RNF-04**: La actualización en tiempo real no debe degradar el rendimiento del navegador del creador.

### 5.2 Seguridad

- **RNF-10**: Contraseñas almacenadas con hash moderno (bcrypt/argon2id vía `Hash::make`).
- **RNF-11**: Protección CSRF en todos los formularios y endpoints POST.
- **RNF-12**: Validación server-side obligatoria; la validación client-side es complementaria.
- **RNF-13**: Aislamiento estricto de datos: query scope por `user_id` en todas las operaciones del creador.
- **RNF-14**: URLs públicas usan identificadores no secuenciales (UUID o slug aleatorio) para evitar enumeración.
- **RNF-15**: Rate limiting en el endpoint público de envío para mitigar spam/abuso.
- **RNF-16**: Sanitización de cualquier entrada mostrada en el panel (prevención XSS).
- **RNF-17** (V1.1): Políticas de contraseña y throttle de intentos de login.

### 5.3 Disponibilidad y confiabilidad

- **RNF-20**: Disponibilidad objetivo MVP: 99.5%.
- **RNF-21**: Las exportaciones deben ser transaccionales e íntegras; ante fallo, no se entrega un archivo parcial.
- **RNF-22**: Backups automáticos de la base de datos (responsabilidad de infraestructura).

### 5.4 Escalabilidad

- **RNF-30**: El diseño debe soportar al menos 100 formularios por creador y 50.000 respuestas por formulario sin degradación.
- **RNF-31**: La exportación y las consultas de respuestas deben usar índices adecuados (formulario_id, fecha).
- **RNF-32**: La recopilación pública debe poder atender picos de tráfico sin afectar el panel administrativo (separación de rutas/recursos).

### 5.5 Usabilidad y accesibilidad

- **RNF-40**: El formulario público debe ser responsive (mobile-first).
- **RNF-40**: El panel administrativo debe ser usable en desktop y tablet.
- **RNF-41**: Labels asociados a inputs; navegación por teclado básica en el formulario público.
- **RNF-42**: Mensajes de error de validación comprensibles y junto al campo correspondiente.

### 5.6 Mantenibilidad y buenas prácticas

- **RNF-50**: Código siguiendo estándares PSR-12 y guidelines de Laravel.
- **RNF-51**: Migraciones de base de datos versionadas y reversibles.
- **RNF-52**: Configuración externalizada en `.env` (sin secretos en el repositorio).
- **RNF-53**: Cobertura de tests mínima en flujos críticos: registro, creación de formulario, envío público, exportación.

### 5.7 Compatibilidad

- **RNF-60**: Navegadores soportados: Chrome, Firefox, Safari, Edge (últimas 2 versiones).
- **RNF-61**: El archivo `.xlsx` debe abrirse correctamente en Microsoft Excel, Google Sheets y LibreOffice Calc.

---

## 6. Recomendación del Stack Tecnológico

### 6.1 Justificación de la elección

El stack propuesto combina un **único lenguaje y framework (PHP/Laravel)** para todo el sistema, lo que reduce complejidad operativa y facilita el mantenimiento. La separación entre **back office (FilamentPHP)** y **front público (Livewire)** permite optimizar cada superficie sin duplicar lógica de negocio, compartiendo modelos y reglas de validación.

| Capa                  | Tecnología              | Rol en el producto                                                                                            |
| --------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------- |
| Backend / Framework   | Laravel (PHP 8.x)       | Framework base: routing, Eloquent ORM, validación, colas, middleware, seguridad (CSRF, auth).                |
| Back office (admin)   | FilamentPHP             | Panel administrativo del creador: CRUD de formularios, gestión de respuestas, exportación. Genera UI admin rica con poco código. |
| Front público         | Livewire 3              | Renderizado reactivo del formulario público, validación client-side en vivo, actualización en tiempo real del panel sin JS pesado. |
| Base de datos         | MariaDB                 | Almacenamiento relacional de usuarios, formularios, campos y respuestas. Compatible MySQL, robusta y opensource. |
| Exportación Excel     | Maatwebsite/Laravel-Excel | Generación de archivos `.xlsx` a partir de colecciones Eloquent.                                             |
| Tiempo real (opcional)| Livewire polling / Laravel Echo + Pusher/WebSocket | Refresco en vivo de respuestas. MVP puede iniciar con polling; escalar a eventos si se requiere baja latencia. |
| Autenticación         | Laravel Breeze / Fortify| Scaffolding de registro, login, reset password.                                                              |
| Frontend assets       | Tailwind CSS + Vite     | Estilos consistentes tanto en Filament como en el front público Livewire.                                    |

### 6.2 Notas de arquitectura por componente

- **FilamentPHP** se reserva exclusivamente para el panel **privado del creador**. No se usa para renderizar el formulario público, ya que su UX admin no es óptima para el encuestado final.
- **Livewire** se usa en el **front público** porque permite validar y reaccionar sin escribir JavaScript complejo, manteniendo el código en PHP y alineado con el resto del stack.
- **MariaDB** cubre los requisitos relacionales (claves foráneas, índices, transacciones para exportaciones íntegras).
- La **exportación a Excel** se ejecuta de forma síncrona en MVP; si el volumen crece, se moverá a una **cola (queue worker)** para evitar timeouts.

---

## 7. Modelo de Datos (alto nivel)

Entidades principales y sus relaciones (borrador conceptual, a refinar en la fase de diseño):

```
User (creador)
  id, name, email, email_verified_at, password, timestamps

Form
  id, user_id (FK), title, description, slug (public URL),
  status (draft|published|paused|closed),
  opens_at, closes_at, max_responses,
  timestamps

FormField
  id, form_id (FK), type, label, key, help_text,
  is_required, options (JSON), sort_order, validation_rules (JSON),
  timestamps

Response
  id, form_id (FK), submitted_at,
  metadata (JSON: ip, user_agent)

ResponseValue
  id, response_id (FK), form_field_id (FK),
  value (text/JSON según tipo de campo)
```

Relaciones:

- `User 1—N Form`
- `Form 1—N FormField`
- `Form 1—N Response`
- `Response 1—N ResponseValue`
- `ResponseValue N—1 FormField`

Notas:

- Los valores de respuesta se normalizan por campo para facilitar exportación columnar y consultas por campo.
- Para campos de selección, `options` se guarda en el `FormField`; el valor elegido en `ResponseValue`.
- Los archivos subidos (V1.1) se almacenan en disco/S3 y `ResponseValue` guarda la ruta.

---

## 8. Arquitectura de Alto Nivel

```
                      +---------------------------+
                      |        Creador            |
                      +-------------+-------------+
                                    |
              +---------------------+---------------------+
              |                                           |
      Panel administrativo (privado)              Front público (sin auth)
      FilamentPHP + Livewire                       Livewire 3
              |                                           |
              +---------------------+---------------------+
                                    |
                          +---------+---------+
                          |   Aplicación      |
                          |   Laravel (PHP)   |
                          +---------+---------+
                                    |
                          +---------+---------+
                          |     MariaDB       |
                          +-------------------+
```

- **Rutas privadas** (panel): middleware `auth`, scope por `user_id`.
- **Rutas públicas** (formulario): middleware propio que valida estado del formulario (`published`, dentro de vigencia, sin cupo excedido).
- **Exportación**: endpoint del panel que genera `.xlsx` vía Laravel-Excel; futura migración a cola.
- **Tiempo real**: en MVP, Livewire `wire:poll` en la vista de respuestas; futuro paso a Laravel Echo si se necesita notificación push.

---

## 9. Roadmap y Entregables por Fase

| Fase     | Alcance                                                                                          | Entregables principales                                              |
| -------- | ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------- |
| Fase 0   | Setup del proyecto Laravel + Filament + Livewire + MariaDB + auth scaffold                       | Repositorio, migraciones iniciales, login/registro funcionando       |
| Fase 1   | Modelo de datos (Form, FormField) + CRUD de formularios en Filament + constructor de campos      | Crear/editar/reordenar campos, guardar formulario                    |
| Fase 2   | Publicación, URL pública, render del formulario con Livewire + validación + envío de respuestas  | Formulario público funcional, almacenamiento de respuestas           |
| Fase 3   | Panel de respuestas en Filament + visualización + detalle individual                             | Listado y detalle de respuestas                                      |
| Fase 4   | Tiempo real (Livewire polling) + exportación a Excel                                              | Refresco en vivo, descarga `.xlsx`                                   |
| Fase 5   | Refinamiento UX, responsive, tests de flujos críticos, hardening de seguridad                    | MVP lanzable                                                         |
| Post-MVP | V1.1: validaciones avanzadas, previsualización, vigencia/cupo, búsqueda, exportación por fechas, archivos, métricas | Incrementos priorizados                                             |
| V2       | Lógica condicional, personalización de marca, login social, CSV, respuesta única por encuestado  | Evolución del producto                                               |

---

## 10. Riesgos, Supuestos y Fuera de Alcance

### 10.1 Supuestos

- El producto se autohostea en infraestructura del cliente (no es un SaaS multi-tenant comercial gestionado por un proveedor en MVP).
- El volumen inicial por formulario no excede las decenas de miles de respuestas.
- El encuestado no requiere cuenta ni autenticación.

### 10.2 Riesgos y mitigaciones

| Riesgo                                                  | Impacto | Mitigación                                                                      |
| ------------------------------------------------------- | ------- | ------------------------------------------------------------------------------- |
| Sobrecarga del endpoint público por spam/bots           | Alto    | Rate limiting, honeypot, CAPTCHA opcional (V2), validación server-side estricta. |
| Degradación de exportaciones con volúmenes altos        | Medio   | Índices en `form_id` y `submitted_at`; migrar exportación a cola en V1.1.       |
| Abuso de URLs públicas predecibles                      | Medio   | Slugs aleatorios no enumerables; no usar IDs secuenciales en la URL pública.    |
| Pérdida de datos por exportación parcial                | Alto    | Generación transaccional; validar integridad antes de entregar el archivo.      |
| Fugas de datos cross-tenant                             | Crítico | Scope global por `user_id`; tests de aislamiento; policies en Filament.         |

### 10.3 Fuera de alcance (MVP)

- Multi-tenancy con billing y planes de suscripción.
- Notificaciones por email al creador por cada respuesta (puede incluirse en V1.1).
- Lógica condicional entre campos (V2).
- Personalización avanzada de branding del formulario público (V2).
- Webhooks e integraciones con CRMs externos (V2).
- Analíticas avanzadas y reportes gráficos (post-MVP).
- Aplicación móvil nativa.

---

## Aprobación

| Rol                 | Nombre | Fecha | Firma |
| ------------------- | ------ | ----- | ----- |
| Producto            |        |       |       |
| Arquitectura        |        |       |       |
| Stakeholder técnico |        |       |       |

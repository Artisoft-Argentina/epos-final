# IA, chat y Telegram

Las funciones de inteligencia artificial de EPOS: el chat con el asistente, los bots de Telegram que pueden
crear y autorizar facturas, y los proveedores de IA que las alimentan. El asistente de compras (lectura de
facturas en PDF) está en [compras.md](compras.md).

> **Qué se verifica y cómo:** los casos están en [../casos-prueba/administracion.md](../casos-prueba/administracion.md)
> (`ADM-02`, `ADM-10`, `ADM-11`); la lectura de PDFs, en `AsistenteComprasTest`. Los bots de Telegram no tienen
> tests: `POST api/telegram/webhook/*` está declarado como ruta "sin caso" porque lo llama Telegram.

## Proveedores de IA

`AI_PROVIDER` elige el motor de los bots de Telegram (`config/telegram-agents.php`):

| Valor | Servicio | Configuración |
|---|---|---|
| `groq` | Groq, modelo `llama-3.3-70b-versatile` (30 s de timeout, 1.000 tokens) | `GROQ_API_KEY` |
| `custom` | Una API propia (`CustomApiService`) | `CUSTOM_API_URL` |
| `ollama` (y cualquier otro valor) | Ollama local | `OLLAMA_API_URL`, `OLLAMA_MODEL` |

El asistente de compras usa siempre Groq. Si falta la clave, avisa que el asistente "no está configurado".

## Quién puede hacer qué

| Función | Roles con permiso |
|---|---|
| Chat (`chat.index`, `chat.send`) | `admin`, `superadmin`, `vendedor` |
| Vincular Telegram (`telegram`, `telegram.verify`) | `admin`, `superadmin`, `vendedor` |
| Asistente de compras | `admin`, `superadmin` |

## Flujo 1: Chat

Pantalla `GET /chat`; cada mensaje es `POST /chat/send` (`ADM-10`).

1. Valida el mensaje (obligatorio, hasta 1.000 caracteres) y el historial (hasta 100 entradas, cada una de `user` o `assistant`).
2. El **historial lo manda el navegador** en cada pedido; el servidor no lo guarda.
3. Reenvía todo a una API externa (`CUSTOM_API_URL` + `/chat`, por defecto `http://localhost:81`, desde `config/telegram-agents.php`) con un
   timeout de 5 minutos y devuelve la respuesta tal cual.
4. Si el asistente no responde o contesta con error, avisa "El asistente no está disponible por ahora. Si sigue así, avisale a un administrador." con código 503.

## Flujo 2: Vincular una cuenta de Telegram

Hay dos bots, uno de **administración** (`admin`) y otro de **ventas** (`vendedor`), cada uno con su token y su
webhook (`POST /api/telegram/webhook/admin` y `/vendedor`, excluidos del CSRF).

```mermaid
sequenceDiagram
    actor Usuario
    participant Bot as Bot de Telegram
    participant EPOS
    Usuario->>Bot: /start
    Bot->>EPOS: webhook
    EPOS->>EPOS: Crea el TelegramUser sin verificar<br/>y genera un código de 6 caracteres
    EPOS-->>Usuario: Código de verificación
    Usuario->>EPOS: Configuración → Telegram: ingresa el código
    EPOS->>EPOS: Asocia el TelegramUser con su usuario<br/>y lo marca verificado
    Usuario->>Bot: Cualquier mensaje
    Bot->>EPOS: webhook → responde la IA
```

- Los webhooks se registran con `php artisan telegram:setup-webhooks` (`--delete` los quita).
- **Mientras no esté verificado**, cualquier mensaje distinto de `/start` recibe "Debes vincular tu cuenta
  primero".
- Verificar (`POST settings/telegram/verify`, `ADM-11`): busca el `TelegramUser` con ese código que aún no esté
  verificado y lo asocia con el usuario logueado. Un código inválido o ya usado se rechaza. La ruta admite 6 intentos por minuto.

## Flujo 3: Conversar con el bot

Para cada mensaje de un usuario verificado (`TelegramWebhookController`):

1. Guarda la última interacción y muestra "escribiendo…".
2. Arma la conversación: un *system prompt* según el bot, **los últimos 5 intercambios** guardados
   (`TelegramConversation`) y el mensaje nuevo.
3. Llama al modelo con las herramientas disponibles. Si el modelo pide ejecutar herramientas, las corre y le
   devuelve el resultado, **hasta 5 vueltas**, y responde con el texto final.
4. Guarda el intercambio y responde por Telegram.

**Herramientas** que puede invocar el modelo (las mismas en los dos bots):

| Herramienta | Qué hace |
|---|---|
| `search_client` | Busca clientes |
| `search_product` | Busca hasta 5 artículos por nombre o SKU, con stock y precios |
| `create_sale` | Crea una venta con los artículos indicados, en el punto de venta predeterminado: letra A/B/C, número del punto de venta, entregas **pendientes** |
| `authorize_invoice` | Autoriza la venta en ARCA ([facturacion-arca.md](facturacion-arca.md)) y, opcionalmente, intenta mandar el PDF por mail |
| `create_and_send_invoice` | Hace las tres cosas en un solo paso |

## Gaps conocidos

Algunos de estos puntos son de **seguridad**: conviene atenderlos antes de usar los bots con datos reales.

| Qué | Detalle |
|---|---|
| **El webhook no valida que lo llame Telegram** | `TELEGRAM_WEBHOOK_SECRET` existe en la configuración, pero ningún código lo lee, y `setWebhook` no manda `secret_token`. Quien conozca la URL y el `telegram_id` de un usuario verificado puede enviar mensajes como él, incluso para crear y autorizar facturas |
| **Las herramientas no revisan permisos ni reglas de venta** | `create_sale` no pasa por `SaleService`: fija la alícuota en 21 %, acepta el precio que mande el modelo (sin piso de costo; si no manda uno, usa el de la lista del POS), ignora el punto de venta asignado al usuario y deja la venta como "contado" aunque quede pendiente de pago. Los dos bots tienen las mismas herramientas |
| **El correo con la factura nunca sale** | `authorize_invoice` renderiza las vistas `facturas.pdf` y `emails.factura`, que **no existen** (la factura está en `pdf.factura`): la factura se autoriza, pero el envío falla y la respuesta lo informa como error |
| **`/start` guarda un usuario provisorio con `user_id = 1`** | Hasta que se verifica, el `TelegramUser` queda asociado al usuario con id 1 |
| **Una persona no puede usar los dos bots** | `telegram_id` es único en la base, pero el código busca por `telegram_id` y `bot_type`: el segundo `/start` falla |
| **La tabla `telegram_conversations` no coincide con su modelo** | La migración crea `telegram_id`, `role` y `content`, pero `TelegramConversation` y el bot usan `telegram_user_id`, `user_message`, `bot_response` y otras: en una base creada desde las migraciones el bot no puede guardar la charla. `telegram_users` ya se corrigió (columnas de verificación) |
| **`AI_PROVIDER=openai` no funciona** | Figura en la configuración, pero el selector solo conoce `groq`, `custom` y `ollama`; cualquier otro valor cae a Ollama. `.env.example` trae `ollama` y la configuración, `groq` |
| **El chat no usa las herramientas del sistema** | Es un reenvío a una API externa; no consulta ventas ni stock por su cuenta |
| **Código sin uso** | `FunctionCallingService`, `TextToSqlService` (una IA que arma consultas SQL) y `App\Services\OllamaService` no los llama nadie. Conviene eliminarlos |
| **Nombres en español** | Las herramientas reciben `cliente_id`, `articulo_id`, `cantidad` y `precio` |

# putTravel: reservas sin pago

POST /api/operacion/putTravel/ conserva sus parámetros. status=1 crea una reserva PENDIENTE en recolecciones; fecha se guarda como fecha_recoleccion. monto es el importe pendiente: total y restante reciben ese monto, anticipo=0, forma_pago=NULL, id_boletos=NULL y taquilla=APP.

La respuesta es status=Success, id_boletos, total, anticipo y restante. Por compatibilidad con el consumidor, id_boletos contiene el folio de la reserva (recolecciones.id_recoleccion); no se inserta en boletos. No acumula/canjea puntos ni consume promociones al reservar. Sustituye el comportamiento de API descrito anteriormente en PRIMERA_COMPRA.md.

La columna destino del módulo de recolecciones representa históricamente el lugar de recogida; por compatibilidad recibe el origen solicitado. origen y destino_viaje conservan ambos extremos enviados por la app. Al liquidar, el boleto toma esos extremos y conserva la taquilla APP. Las recolecciones antiguas sin esos datos mantienen la ruta habitual hacia AIFA.

Migración local aplicada: migrations/011_recolecciones_app.sql.

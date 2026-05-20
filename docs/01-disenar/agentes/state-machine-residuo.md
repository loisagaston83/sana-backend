# State machine del residuo — SANA V2

> Diseño anticipado. En el MVP esta state machine no existe como componente runtime. Ver sección "Nota sobre el MVP" al final.

## Los 7 estados del ciclo de vida

```
Generado → Recolección solicitada → En ruta → Recolectado → Recibido en planta → En tratamiento → Dispuesto
```

## Tabla de transiciones

| Estado | Agente dueño | Trigger de entrada | Output / evento emitido |
|---|---|---|---|
| Generado | Trazabilidad | Foto capturada + metadata de origen; IA clasifica tipo | LOTE_GENERADO; QR/RFID vinculado |
| Recolección solicitada | Logística | Solicitud manual del cliente o trigger predictivo | SOLICITUD_RECOL; Logística arma ruta VRP |
| En ruta | Logística | Asignación de chofer y ruta optimizada | ETA_ESTIMADO al portal; tracking GPS |
| Recolectado | Orquestador (handoff doble) | QR escaneado + foto + firma digital del generador | RECOL_COMPLETADA (Logística) + LOTE_TRANSFERIDO (Trazabilidad); trigger de manifiesto |
| Recibido en planta | Trazabilidad | Escaneo QR/RFID; match contra manifiesto | DISCREPANCIA si desajuste; RECEPCION_OK si match; asignación de proceso |
| En tratamiento | Trazabilidad | Asignación de proceso según tipo de residuo | Registro de parámetros de ciclo; alerta mantenimiento |
| Dispuesto | Trazabilidad | Confirmación de disposición final | DISPOSICION_CONFIRMADA; trigger de certificado |

---

## Handoff doble en "Recolectado"

El estado Recolectado requiere confirmación de dos agentes: el orquestador emite RECOL_COMPLETADA a Logística Y LOTE_TRANSFERIDO a Trazabilidad en paralelo, y espera confirmación de ambos antes de avanzar.

**Zona gris pendiente:** ¿cuánto tiempo espera si solo llega uno? ¿Qué pasa si el segundo no llega nunca (chofer offline)? ¿Cómo se manejan eventos fuera de orden? Ver `zonas-grises.md` ítem 1.

---

## Nota sobre el MVP

En el MVP no existe esta state machine como componente runtime. El estado del Pickup en la base de datos (`pending → arrived → in_progress → completed → cancelled`) es la versión simplificada que cubre las necesidades operativas del MVP.

El mapeo entre los estados del MVP y los 7 estados del orquestador futuro está en `mapeo-pickup-lote.md`.

# Notas para Google Stitch

Este proyecto mantiene frontend vanilla: HTML, CSS y JavaScript sin herramientas de build.

## Flujo sugerido

1. Generar o capturar una referencia visual en Google Stitch.
2. Extraer colores principales con una herramienta de color picker.
3. Mapear los colores a `frontend/assets/css/variables.css`.
4. Guardar logos o imágenes en `frontend/assets/branding/`.
5. Reemplazar referencias visuales desde HTML/CSS sin introducir frameworks.
6. Mantener `STITCH_API_KEY` y `STITCH_PROJECT_ID` solo en `backend/.env` para una futura integración desde backend.

## Mapeo base desde la referencia adjunta

- Azul marino principal: `--color-background` o `--color-primary`.
- Azul profundo secundario: `--color-surface`.
- Rojo acento: acciones destacadas o separadores.
- Blanco/gris claro: superficies y texto en temas claros futuros.

La aplicación de branding detallada pertenece a Fase 7.

# 22. Respaldos y bitácora

Dos módulos: uno guarda copias de todo, el otro registra quién hizo qué.

**Menú:** Administración → Respaldos y Administración → Auditoría. Los dos,
solo para el Administrador.

## Respaldos

![Los respaldos de la base](img/respaldos-lista.webp)

Un respaldo es **un archivo con toda la base de datos**: la estructura y los
datos completos, desde los horarios hasta la última inscripción.

Con **Generar respaldo ahora** se crea uno, y queda en la lista con su fecha,
su tamaño, cuántas tablas y cuántos registros trae, y quién lo generó. Cada
renglón tiene tres botones:

- **Descargar**, que baja el archivo `.sql`.
- **Restaurar**, que devuelve la base a como estaba ese día.
- **Eliminar del historial.**

### Dos advertencias

> **Descárgalos y guárdalos fuera del hosting.** Si el servidor se
> pierde, se pierden también los respaldos que estén en él.

> **Restaurar reemplaza todo lo que hay hoy.** Lo capturado después de esa
> fecha desaparece. El botón **Restaurar** no hace nada hasta que se
> marca la casilla *«Entiendo que esto reemplaza todos los datos actuales y
> quiero continuar»*. Antes de tocar nada, **genera solo un respaldo
> del estado actual**, con el que se puede volver atrás. Esa copia aparece en la lista como un respaldo más, con la fecha y la
> hora de ese momento; junto a ella queda un renglón de tipo *Restauración* que
> anota qué respaldo se restauró y si terminó bien.

Genera un respaldo antes de cada cambio grande —una carga masiva, una limpieza de
datos, un cambio de servidor—.

## La bitácora

![La bitácora](img/auditoria-lista.webp)

Registra **quién hizo qué, y cuándo**: cada alta, cada cambio, cada borrado, y
también las consultas de datos personales —quién abrió una inscripción, quién
entró a los mensajes de contacto—.

Se puede filtrar por **usuario**, por **tipo de acción**, por **tabla** —el
dato que se tocó: avisos, eventos, inscripciones…— y por fechas, **desde** y
**hasta**. Lo filtrado se puede bajar a una hoja de cálculo con **Exportar
CSV**, arriba a la derecha.

Cuando el administrador usa «Usar como…», la bitácora anota también quién es
él en realidad.

## Rutina recomendada

1. **Un respaldo al mes**, y otro antes de cualquier cambio grande.
2. **Descargarlo** y guardarlo fuera del servidor.
3. **Una mirada a la bitácora** cuando algo no cuadre, no todos los días.
4. **Una revisión de las cuentas** (capítulo 20) cada cierto tiempo, para
   cerrar los accesos que ya no hacen falta.

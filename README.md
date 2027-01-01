<div align="center">

# Anual

**El año contable de FacturaScripts, preparado en un clic y medido de un vistazo.**

[![Release](https://img.shields.io/github/v/release/josAlba/FS_Anual?label=release)](https://github.com/josAlba/FS_Anual/releases/latest)
![FacturaScripts](https://img.shields.io/badge/FacturaScripts-2025.81%2B-0d6efd)
![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4)
[![Licencia](https://img.shields.io/badge/licencia-GPL--3.0-green)](LICENSE)

[Descargar](https://github.com/josAlba/FS_Anual/releases/latest) · [Instalación](#instalación) · [KPI anual](#kpi-anual) · [Preparar año](#preparar-año) · [Desarrollo](#desarrollo)

![Informe KPI anual con el total de ventas, gastos, balance y la evolución por meses](docs/img/kpi-anual.png)

</div>

## Qué incluye

| Pantalla | Menú | Para qué sirve |
|---|---|---|
| **KPI anual** | Informes → KPI anual | Ventas, gastos y balance del año, por meses y trimestres, frente al año anterior. |
| **Preparar año** | Contabilidad → Preparar año | Crea el ejercicio y las cuentas y subcuentas que falten. |

## Instalación

Requiere FacturaScripts **2025.81** o superior y PHP **8.0** o superior.

1. Descarga `Anual-<versión>.zip` de la [última release](https://github.com/josAlba/FS_Anual/releases/latest).
2. En FacturaScripts, entra en **Administrador → Plugins**, sube el ZIP y activa **Anual**.

> [!IMPORTANT]
> No uses los archivos «Source code» de la release: su carpeta no se llama como el plugin y FacturaScripts los rechaza.

Para actualizar, sube el ZIP de la versión nueva de la misma forma.

## KPI anual

- **Resumen del año:** total de ventas, total de gastos y balance, con la variación frente al año anterior.
- **Gráfica mensual y trimestral:** las barras del año elegido, sobre las del año anterior. Al pasar el ratón, o al recorrerlas con el teclado, se ven los importes.
- **Detalle:** tabla con cada mes y el subtotal de cada trimestre.
- **Diseño adaptable** a móvil, con animaciones que se desactivan si el sistema pide reducir el movimiento.

![Gráfica por trimestres con el balance de cada uno](docs/img/kpi-trimestres.png)

<details>
<summary><b>Ver la tabla de detalle</b></summary>

![Tabla mensual de ventas, gastos y balance con subtotales por trimestre](docs/img/kpi-detalle.png)

</details>

### Cómo se calcula

| Concepto | Cálculo |
|---|---|
| Ventas | Suma del neto (sin impuestos) de las facturas de cliente. |
| Gastos | Suma del neto de las facturas de proveedor. |
| Balance | Ventas − gastos. |

- Se incluyen todas las facturas de la empresa elegida, **en cualquier estado** y estén o no pagadas. Las rectificativas restan.
- Los importes en otra divisa se convierten a la predeterminada con el cambio de cada factura.
- Cada factura cuenta en el mes de su fecha.
- Con el año en curso a medias, los totales se comparan con **las mismas fechas** del año anterior.
- No lee asientos: nóminas, amortizaciones y otros gastos sin factura de proveedor no aparecen. No sustituye a la cuenta de pérdidas y ganancias.

Las capturas usan datos de ejemplo.

## Preparar año

![Pantalla Preparar año mostrando las cuentas y subcuentas que faltan](docs/img/preparar-anual.png)

1. Haz una copia de seguridad de la base de datos.
2. Abre **Contabilidad → Preparar año** y elige el año y, si tienes varias, la empresa.
3. Elige de dónde copiar las cuentas:
   - **Automático:** el último ejercicio anterior de la empresa que tenga plan contable, con tus subcuentas de clientes, proveedores y bancos. Si no hay ninguno, el plan por defecto.
   - **Plan contable por defecto del país:** el que incluye FacturaScripts.
   - **Un ejercicio concreto.**
4. Pulsa **Ver qué falta** para revisarlo sin guardar nada, o **Crear lo que falta**.

Puedes repetirlo cuando quieras: solo añade lo que falte.

### Garantías y límites

- No modifica ni borra cuentas existentes, aunque su descripción o su cuenta especial sean distintas.
- Se guarda todo o nada: si falla una cuenta, no se guarda ningún cambio.
- No crea asientos, no traspasa saldos y no cierra el año anterior. Para eso sigue usando **Cerrar ejercicio** de FacturaScripts.
- No crea secuencias de documentos: FacturaScripts las crea al hacer el primer documento del año.
- No añade cuentas a un ejercicio cerrado ni mezcla subcuentas de distinta longitud.
- Los ejercicios nuevos van del 1 de enero al 31 de diciembre. Si tu empresa usa otras fechas, crea antes el ejercicio a mano: el plugin usa el que empiece en el año elegido.

## Desarrollo

Con Docker, este comando deja un FacturaScripts 2025.81 con el plugin activo en <http://localhost:8095>. El usuario de pruebas está en `dev/install.sh`.

```bash
dev/install.sh
```

Tras cambiar el código, vuelve a ejecutarlo para desplegar los cambios. Para parar los contenedores:

```bash
docker compose -f dev/docker-compose.yml down
```

Los datos quedan en `dev/data`; bórralo para empezar de cero.

**Tests.** Los de `Test/main` siguen el sistema de tests de plugins de FacturaScripts: se copian a `Test/Plugins` de una instalación de desarrollo y se lanzan con `phpunit -c phpunit-plugins.xml`.

**Publicar una versión.** Cambia `version` en `facturascripts.ini`. Al llegar a `main`, GitHub Actions crea la release con el ZIP instalable.

## Licencia

[GPL-3.0](LICENSE)

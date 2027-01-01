# Anual

Plugin para **FacturaScripts**, probado en la versión **2025.81** (la mínima necesaria), que prepara un año contable: crea el ejercicio, si no existe, y todas las cuentas y subcuentas que le falten.

## Instalación

1. Descarga `Anual-<versión>.zip` de la [última release](https://github.com/josAlba/FS_Anual/releases/latest). No uses los archivos «Source code»: su carpeta no se llama como el plugin y FacturaScripts los rechaza.
2. En FacturaScripts, entra en **Administrador → Plugins**, sube el ZIP y activa **Anual**.

## Uso

1. Haz una copia de seguridad de la base de datos.
2. Abre **Contabilidad → Preparar año** y elige el año y, si tienes varias, la empresa.
3. Elige de dónde copiar las cuentas:
   - **Automático**: el último ejercicio anterior de la empresa que tenga plan contable, con tus subcuentas de clientes, proveedores y bancos. Si no hay ninguno, el plan por defecto.
   - **Plan contable por defecto del país**: el que incluye FacturaScripts.
   - **Un ejercicio concreto**.
4. Pulsa **Ver qué falta** para revisarlo sin guardar nada, o **Crear lo que falta**.

Puedes repetirlo cuando quieras: solo añade lo que falte.

## Qué hace y qué no

- No modifica ni borra cuentas existentes, aunque su descripción o su cuenta especial sean distintas.
- Se guarda todo o nada: si falla una cuenta, no se guarda ningún cambio.
- No crea asientos, no traspasa saldos y no cierra el año anterior. Para eso sigue usando **Cerrar ejercicio** de FacturaScripts.
- No crea secuencias de documentos: FacturaScripts las crea al hacer el primer documento del año.
- No añade cuentas a un ejercicio cerrado ni mezcla subcuentas de distinta longitud.
- Los ejercicios nuevos van del 1 de enero al 31 de diciembre. Si tu empresa usa otras fechas, crea antes el ejercicio a mano: el plugin usa el que empiece en el año elegido.

## Desarrollo

Con Docker, este comando deja un FacturaScripts 2025.81 con el plugin activo en <http://localhost:8095>. El usuario de pruebas está en `dev/install.sh`:

```bash
dev/install.sh
```

Tras cambiar el código, vuelve a ejecutarlo para desplegar los cambios. Para empezar de cero, para los contenedores y borra `dev/data`:

```bash
docker compose -f dev/docker-compose.yml down
```

Los tests de `Test/main` siguen el sistema de tests de plugins de FacturaScripts: se copian a `Test/Plugins` de una instalación de desarrollo y se lanzan con `phpunit -c phpunit-plugins.xml`.

Para publicar una versión, cambia `version` en `facturascripts.ini`. Al llegar a `main`, GitHub Actions crea la release con el ZIP instalable.

## Licencia

[GPL-3.0](LICENSE)

# Rutas 

Base: `http://localhost/Sistema-Panol/api/index.php` 

- Todas las respuestas son JSON.
- Si algo no se puede hacer responde **400**
- Sin sesión abierta responde **401** y el frontend vuelve al login.
- Las fechas viajan como texto. El retiro y el límite de un préstamo los calcula el servidor.

 POST    /login  Iniciar sesión `{usuario, password}`
 POST    /logout  Cerrar sesión 
 GET     /sesion  Quién tiene la sesión abierta 
 GET     /configuracion  Hora límite, turnos y estados 
 GET     /resumen  Números del menú (prestados, vencidos, para reponer) 
 GET     /ubicaciones  Lista de ubicaciones 
 GET     /profesores  Lista de profesores 
 GET     /herramientas  Inventario 
 POST    /herramientas  Agregar herramienta 
 POST    /herramientas/{id}/reposicion  Reponer `{Cantidad}` 
 POST    /herramientas/{id}/reparacion  Enviar a reparación `{Cantidad}` 
 POST    /herramientas/{id}/baja  Dar de baja `{Cantidad}` 
 DELETE  /herramientas/{id}  Eliminar (solo si nunca se prestó) 
 GET     /ejemplares  Equipos que se pueden prestar 
 PATCH   /ejemplares/{id}  Cambiar estado `{Estado_actual}` 
 GET     /prestamos  Lista (filtros: abiertos, estado, texto, profesor, turno, desde,hasta, limite, todos)
 GET     /prestamos/{id}  Un préstamo con su historia 
 POST    /prestamos  Nuevo préstamo `{profesor, items}` 
 POST    /prestamos/{id}/devoluciones  Registrar devolución `{lineas}` 
 POST    /prestamos/{id}/herramientas  Agregar herramienta al pedido 
 GET     /movimientos  Movimientos de stock (filtros: texto, tipo, limite) 
 GET     /personal  Personal del pañol (solo administración) 
 POST    /personal  Agregar pañolero (solo administración) 
 DELETE  /personal/{dni}  Eliminar pañolero (solo administración) 

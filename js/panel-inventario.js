
"use strict";


const VistaInventario = (() => {
  let herramientas = [];
  let ubicaciones = [];
  let accion = null;

  const TITULOS = {
    agregar: "Agregar herramienta",
    reponer: "Reponer",
    reparacion: "Enviar a reparación",
    devolverReparacion: "Registrar regreso de reparación",
    baja: "Dar de baja",
    eliminar: "Eliminar",
    editar: "Editar herramienta"
  };

  function unicos(campo) {
    const valores = [];
    for (let i = 0; i < herramientas.length; i++) {
      const valor = herramientas[i][campo];
      if (valores.indexOf(valor) === -1) {
        valores.push(valor);
      }
    }
    return valores.sort();
  }

  async function mostrar() {
    const lista = await Api.herramientas.listar();
    const ejemplares = await Api.ejemplares.listar();
    const listaUbicaciones = await Api.ubicaciones();
    herramientas = lista;
    ubicaciones = listaUbicaciones;

    $("contenido").innerHTML = html`
      <h2>Inventario</h2>
      <p>${boton("+ Agregar herramienta", "inventario-abrir", { tipo: "agregar", id: 0 })}</p>
      ${formulario()}

      <div class="filtros">
        <label>Buscar herramienta
          <input id="buscarHerramienta" type="search" placeholder="Escribí un nombre..." data-al-cambiar="inventario-filtrar">
        </label>
        <label>Categoría
          <select id="filtroCategoria" data-al-cambiar="inventario-filtrar">
            <option value="">Todas las categorías</option>${opciones(unicos("Categoria"))}
          </select>
        </label>
        <label>Ubicación
          <select id="filtroUbicacion" data-al-cambiar="inventario-filtrar">
            <option value="">Todas las ubicaciones</option>${opciones(unicos("Ubicacion"))}
          </select>
        </label>
        <label>Stock
          <select id="filtroStock" data-al-cambiar="inventario-filtrar">
            <option value="">Todos</option>
            <option value="bajo">Bajo stock</option>
            <option value="normal">Stock normal</option>
            <option value="sin">Sin disponibles</option>
            <option value="reparacion">Con equipos en reparación</option>
          </select>
        </label>
        ${boton("Limpiar filtros", "inventario-limpiar", { clase: "btn secundario" })}
      </div>

      <div class="tarjeta">
        <div class="tabla-contenedor">
          <table>
            <thead><tr>
              <th>Herramienta</th><th>Categoría</th><th>Ubicación</th><th>Disp. / Total</th>
              <th>En reparación</th><th>Mínimo</th><th>Stock</th><th>Acciones</th>
            </tr></thead>
            <tbody id="filasInventario"></tbody>
          </table>
        </div>
        <p id="sinResultados" class="vacio" style="display:none">No hay herramientas que coincidan con esos filtros.</p>
      </div>

      <div class="tarjeta">
        <h3>Equipos individuales</h3>
        <div class="tabla-contenedor">
          ${tabla(["Equipo", "Marca", "Modelo", "Estado"], ejemplares.filter((e) => e.Individual).map((e) => {
            let estado;
            if (e.Estado_actual === "Prestada") {
              estado = etiqueta(TEXTO_ESTADO.Prestada, "amarilla");
            } else {
              estado = html`<select data-al-cambiar="estado-ejemplar" data-id="${e.Id_ejemplar}">${opciones(
                CONFIG.estadosEjemplar.filter((s) => s !== "Prestada").map((s) => ({ valor: s, texto: TEXTO_ESTADO[s] })),
                e.Estado_actual
              )}</select>`;
            }
            return [e.Nombre_herramienta, e.Marca || "Sin especificar", e.Modelo || "-", estado];
          }))}
        </div>
        <p id="mensajeEquipos" class="vacio"></p>
      </div>`;

    filtrar();
  }

  function formulario() {
    if (!accion) {
      return "";
    }

    const h = herramientas.find((x) => x.Id_herramienta === Number(accion.id));
    const tipo = accion.tipo;
    let nombreHerramienta = "";
    if (h) {
      nombreHerramienta = ": " + h.Nombre_herramienta;
    }

    let formularioAgregar = "";
    let formularioCantidad = "";
    let textoEliminar = "";

    if (tipo === "agregar") {
      formularioAgregar = html`
        <div class="fila">
          <label>Nombre
            <input id="nombre" placeholder="Nombre de la herramienta">
          </label>

          <label>Categoría
            <input id="categoria" list="listaCategorias" placeholder="Elegí o escribí una categoría">
            <datalist id="listaCategorias">
              ${opciones(unicos("Categoria"))}
            </datalist>
          </label>

          <label>Ubicación
            <select id="ubicacion">
              ${opciones(ubicaciones.map((u) => ({
                valor: u.Id_ubicacion,
                texto: u.Nombre_panel
              })))}
            </select>
          </label>

          <label>Cantidad
            <input type="number" id="cantidad" min="1" value="1">
          </label>
          <label class="campo-completo"><input type="checkbox" id="esIndividual"> Controlar cada unidad por separado</label>
          <label>Marca <input id="marca" placeholder="Marca del equipo"></label>
          <label>Modelo <input id="modelo" placeholder="Modelo o identificación"></label>
        </div>`;
    }

    if (tipo === "editar" && h) {
      formularioAgregar = html`<div class="fila">
        <label>Nombre <input id="nombre" value="${h.Nombre_herramienta}"></label>
        <label>Categoría <input id="categoria" value="${h.Categoria}"></label>
        <label>Ubicación <select id="ubicacion">${opciones(ubicaciones.map((u) => ({ valor: u.Id_ubicacion, texto: u.Nombre_panel })), h.Id_ubicacion)}</select></label>
        <label>Stock mínimo <input id="stockMinimo" type="number" min="0" value="${h.Stock_minimo}"></label>
      </div>`;
    }
    if (tipo === "eliminar") {
      textoEliminar = html`<p class="vacio">Solo se puede eliminar una herramienta que nunca se prestó. Si ya tiene préstamos, usá "Dar de baja".</p>`;
    } else if (tipo === "reponer" && h && h.Individual) {
      formularioCantidad = html`<div class="fila"><label>Cantidad <input type="number" id="cantidad" min="1" max="1" value="1"></label><label>Marca <input id="marca"></label><label>Modelo <input id="modelo"></label></div>`;
    } else if (tipo !== "agregar" && tipo !== "editar") {
      formularioCantidad = html`<div class="fila"><label>Cantidad <input type="number" id="cantidad" min="1" value="1"></label></div>`;
    }

    return html`
      <div class="tarjeta accion">
        <h3>${TITULOS[tipo]}${nombreHerramienta}</h3>

        ${formularioAgregar}
        ${textoEliminar}
        ${formularioCantidad}

        ${boton("Confirmar", "inventario-confirmar")}
        ${boton("Cancelar", "inventario-cerrar", { clase: "btn secundario" })}
        <p id="mensaje" class="vacio"></p>
      </div>`;
  }

  function coincide(h) {
    const texto = $("buscarHerramienta").value.toLowerCase();
    const stock = $("filtroStock").value;

    if (texto && !h.Nombre_herramienta.toLowerCase().includes(texto)) return false;
    if ($("filtroCategoria").value && h.Categoria !== $("filtroCategoria").value) return false;
    if ($("filtroUbicacion").value && h.Ubicacion !== $("filtroUbicacion").value) return false;
    if (stock === "bajo" && !h.Bajo_stock) {
      return false;
    }
    if (stock === "normal" && h.Bajo_stock) {
      return false;
    }
    if (stock === "sin" && h.Cantidad_disponible > 0) {
      return false;
    }
    if (stock === "reparacion" && h.En_reparacion === 0) {
      return false;
    }
    return true;
  }

  function filtrar() {
    const visibles = herramientas.filter(coincide);

    $("filasInventario").innerHTML = html`${visibles.map((h) => {
      let estadoStock;
      if (h.Bajo_stock) {
        estadoStock = etiqueta("Bajo stock", "roja");
      } else {
        estadoStock = etiqueta("Normal", "verde");
      }
      return html`
      <tr>
        <td>${h.Nombre_herramienta}</td><td>${h.Categoria}</td><td>${h.Ubicacion}</td>
        <td>${h.Cantidad_disponible} / ${h.Cantidad_total}</td><td>${h.En_reparacion}</td><td>${h.Stock_minimo}</td>
        <td>${estadoStock}</td>
        <td class="acciones">
          ${sesion.es_admin ? boton("Editar", "inventario-abrir", { clase: "mini", tipo: "editar", id: h.Id_herramienta }) : ""}
          ${boton("Reponer", "inventario-abrir", { clase: "mini positivo", tipo: "reponer", id: h.Id_herramienta })}
          ${boton("Reparación", "inventario-abrir", { clase: "mini advertencia", tipo: "reparacion", id: h.Id_herramienta })}
          ${!h.Individual && h.En_reparacion > 0 ? boton("Volvió de reparación", "inventario-abrir", { clase: "mini positivo", tipo: "devolverReparacion", id: h.Id_herramienta }) : ""}
          ${boton("Dar de baja", "inventario-abrir", { clase: "mini baja", tipo: "baja", id: h.Id_herramienta })}
          ${boton("Eliminar", "inventario-abrir", { clase: "mini peligro", tipo: "eliminar", id: h.Id_herramienta })}
        </td>
      </tr>`;
    })}`.texto;

    if (visibles.length === 0) {
      $("sinResultados").style.display = "block";
    } else {
      $("sinResultados").style.display = "none";
    }
  }

  function limpiarFiltros() {
    ["buscarHerramienta", "filtroCategoria", "filtroUbicacion", "filtroStock"].forEach((id) => { $(id).value = ""; });
    filtrar();
  }

  async function abrirAccion(tipo, id) {
    if (tipo) {
      accion = { tipo: tipo, id: id };
    } else {
      accion = null;
    }
    await mostrar();
    window.scrollTo(0, 0);
  }

  async function confirmar() {
    const campoCantidad = $("cantidad");
    let cantidad = 0;
    if (campoCantidad) {
      cantidad = parseInt(campoCantidad.value, 10);
    }
    const id = accion.id;

    await conAviso(async () => {
      switch (accion.tipo) {
        case "agregar":
          await Api.herramientas.crear({
            Nombre_herramienta: $("nombre").value,
            Categoria: $("categoria").value,
            Id_ubicacion: Number($("ubicacion").value),
            Cantidad: cantidad,
            Es_individual: $("esIndividual").checked,
            Marca: $("marca").value,
            Modelo: $("modelo").value
          });
          break;
        case "editar": await Api.herramientas.editar(id, { Nombre_herramienta: $("nombre").value, Categoria: $("categoria").value, Id_ubicacion: Number($("ubicacion").value), Stock_minimo: Number($("stockMinimo").value) }); break;
        case "reponer": await Api.herramientas.reponer(id, { Cantidad: cantidad, Marca: $("marca") ? $("marca").value : "", Modelo: $("modelo") ? $("modelo").value : "" }); break;
        case "reparacion": await Api.herramientas.enviarAReparacion(id, cantidad); break;
        case "devolverReparacion": await Api.herramientas.devolverDeReparacion(id, cantidad); break;
        case "baja": await Api.herramientas.darDeBaja(id, cantidad); break;
        case "eliminar": await Api.herramientas.eliminar(id); break;
      }

      accion = null;
      await mostrar();
      await actualizarAvisos();
    });
  }

  registrarAcciones({
    "inventario-filtrar": filtrar,
    "inventario-limpiar": limpiarFiltros,
    "inventario-abrir": (datos) => abrirAccion(datos.tipo, Number(datos.id)),
    "inventario-cerrar": () => abrirAccion(null),
    "inventario-confirmar": confirmar,
    "estado-ejemplar": (datos, campo) => conAviso(async () => {
      await Api.ejemplares.cambiarEstado(datos.id, campo.value);
      await mostrar();
      await actualizarAvisos();
    }, "mensajeEquipos")
  });

  return { mostrar };
})();


const VistaPersonal = (() => {
  async function mostrar() {
    const personal = await Api.personal.listar();
    const profesores = await Api.profesores();
    const turnos = CONFIG.turnos.map((t) => ({ valor: t.nombre, texto: textoTurno(t.nombre) }));

    $("contenido").innerHTML = html`
      <h2>Personal del pañol</h2>
      <div class="dos-columnas">
        <div class="tarjeta">
          ${tabla(["Apellido y nombre", "DNI", "Teléfono", "Turno", ""], personal.map((p) => {
            const esAdmin = p.DNI_usuario === sesion.DNI_usuario || p.DNI_usuario === "admin";
            let nombre = p.Apellido + ", " + p.Nombre;
            let dni = p.DNI_usuario;
            let turno = textoTurno(p.Turno);
            let accionPersonal = html`${boton("Editar", "personal-editar", { clase: "enlace", dni: p.DNI_usuario, apellido: p.Apellido, nombre: p.Nombre, telefono: p.Telefono || "", turno: p.Turno })} ${boton("Eliminar", "personal-eliminar", { clase: "enlace", dni: p.DNI_usuario })}`;

            if (p.DNI_usuario === "admin") {
              nombre = "Administración";
              dni = "-";
              turno = "-";
            }
            if (esAdmin) {
              accionPersonal = "";
            }

            return [nombre, dni, p.Telefono || "-", turno, accionPersonal];
          }))}
          <p id="mensajeLista" class="vacio"></p>
        </div>

        <div class="tarjeta">
          <h3>Agregar pañolero</h3>
          <div class="fila">
            <label>Apellido <input id="apellido"></label>
            <label>Nombre <input id="nombre"></label>
            <label>DNI <input id="dni" maxlength="8" inputmode="numeric"></label>
            <label>Teléfono <input id="telefono" inputmode="tel"></label>
            <label>Turno <select id="turno">${opciones(turnos)}</select></label>
          <label>Contraseña <input id="passwordPersonal" type="password" minlength="6"></label>
          </div>
          ${boton("Agregar", "personal-agregar")}
          <p id="mensaje" class="vacio"></p>
          <small class="nota">Cada pañolero tiene su contraseña propia.</small>
        </div>
      </div>
      <div class="tarjeta">
        <h3>Profesores</h3>
        ${tabla(["Apellido", "Nombre", "Acciones"], profesores.map((p) => [p.Apellido, p.Nombre, html`${boton("Editar", "profesor-editar", { clase: "enlace", id: p.Id_profesor, apellido: p.Apellido, nombre: p.Nombre })} ${boton("Eliminar", "profesor-eliminar", { clase: "enlace", id: p.Id_profesor })}`]))}
        <div class="fila"><label>Apellido <input id="apellidoProfesor"></label><label>Nombre <input id="nombreProfesor"></label></div>
        ${boton("Agregar profesor", "profesor-agregar")}
      </div>`;
  }

  registrarAcciones({
    "profesor-agregar": () => conAviso(async () => { await Api.crearProfesor({ Apellido: $("apellidoProfesor").value, Nombre: $("nombreProfesor").value }); await mostrar(); }),
    "profesor-editar": (d) => conAviso(async () => { const apellido = prompt("Apellido", d.apellido); const nombre = prompt("Nombre", d.nombre); if (apellido === null || nombre === null) return; await Api.editarProfesor(d.id, { Apellido: apellido, Nombre: nombre }); await mostrar(); }),
    "profesor-eliminar": (d) => conAviso(async () => { if (!confirm("¿Eliminar este profesor?")) return; await Api.eliminarProfesor(d.id); await mostrar(); }),
    "personal-editar": (d) => conAviso(async () => {
      const apellido = prompt("Apellido", d.apellido);
      const nombre = prompt("Nombre", d.nombre);
      const telefono = prompt("Teléfono", d.telefono);
      const turno = prompt("Turno: Mañana, Tarde o Noche", d.turno);
      if (apellido === null || nombre === null || telefono === null || turno === null) return;
      const Password = prompt("Nueva contraseña (vacío para mantener)", "");
      const datos = { Apellido: apellido, Nombre: nombre, Telefono: telefono, Turno: turno };
      if (Password) datos.Password = Password;
      await Api.personal.editar(d.dni, datos);
      await mostrar();
    }),
    "personal-agregar": () => conAviso(async () => {
      await Api.personal.agregar({
        Apellido: $("apellido").value,
        Nombre: $("nombre").value,
        DNI_usuario: $("dni").value,
        Telefono: $("telefono").value,
        Turno: $("turno").value,
        Password: $("passwordPersonal").value
      });
      await mostrar();
    }),
    "personal-eliminar": (datos) => conAviso(async () => {
      if (!confirm("¿Eliminar a esta persona del personal del pañol?")) return;
      await Api.personal.eliminar(datos.dni);
      await mostrar();
    }, "mensajeLista")
  });

  return { mostrar };
})();

//panel del pañol: Préstamos

"use strict";

//Ventana de un préstamo (se abre desde Préstamos e Historial)
// modos: ver, devolver y editar

const VentanaPrestamo = (() => {
  let abierta = null; // { id, modo }

  async function abrir(id, modo) {
    if (modo === undefined) {
      modo = "ver";
    }
    abierta = { id: Number(id), modo: modo };
    await dibujar();
  }

  function cerrar() {
    abierta = null;
    $("capaVentana").classList.remove("abierta");
    $("capaVentana").innerHTML = "";
  }

  async function cambiarModo(modo) {
    abierta.modo = modo;
    await dibujar();
  }

  //actualiza también la pantalla de atrás
  async function despuesDeCambiar() {
    await dibujar();
    await refrescarPantalla();
  }

  function estadoDeItem(item) {
    if (item.pendientes > 0) {
      return etiqueta("🔴 Sin devolver", "roja");
    }
    if (item.rotas > 0 && item.devueltas > 0) {
      let palabra = "rotas";
      if (item.rotas === 1) {
        palabra = "rota";
      }
      return etiqueta(`✅ ${item.devueltas} bien · 🔴 ${item.rotas} ${palabra}`, "amarilla");
    }
    if (item.rotas > 0) {
      return etiqueta("🔴 Roto", "roja");
    }
    return etiqueta("✅ Devuelto", "verde");
  }

  async function dibujar() {
    const p = await Api.prestamos.obtener(abierta.id);
    const total = totales(p);
    const modo = abierta.modo;
    const editando = modo === "editar";
    const devolviendo = modo === "devolver";
    let ejemplares = [];
    if (editando) {
      const listaEjemplares = await Api.ejemplares.listar();
      ejemplares = listaEjemplares.filter((e) => e.Prestable > 0);
    }

    const titulos = ["Herramienta", "Pedidas", "Devueltas", "Rotas", "Faltan", "Estado"];
    if (devolviendo) {
      titulos.push("Vuelven bien", "Vuelven rotas");
    }

    const filas = p.items.map((item) => {
      const celdas = [item.Nombre, item.pedidas, item.devueltas, item.rotas, item.pendientes, estadoDeItem(item)];

      if (devolviendo) {
        function campo(tipo) {
          if (item.pendientes > 0) {
            return html`<input type="number" min="0" max="${item.pendientes}" value="0" data-devolucion="${tipo}" data-ejemplar="${item.Id_ejemplar}" data-max="${item.pendientes}">`;
          }
          return "-";
        }
        celdas.push(campo("bien"), campo("rotas"));
      }
      return celdas;
    });

    let botonesPrestamo = "";
    if (p.Estado_prestamo === "Activo") {
      botonesPrestamo = html`<div class="botonera">${botonesDe(modo)}</div>`;
    }

    let formularioHerramientas = "";
    if (editando) {
      formularioHerramientas = html`
        <h3>Agregar herramientas al pedido</h3>
        <div class="fila fila-herramienta">
          <label>Herramienta
            <select id="ejemplarExtra" data-al-cambiar="ajustar-cantidad-extra">
              ${opciones(ejemplares.map(textoDeEjemplar))}
            </select>
          </label>
          <label>Cantidad <input type="number" id="cantidadExtra" min="1" value="1"></label>
          ${boton("Agregar", "agregar-al-pedido", { clase: "btn secundario" })}
        </div>`;
    }

    $("capaVentana").innerHTML = html`
      <div class="ventana">
        <div class="ventana-cabecera">
          <div><h2>Préstamo #${p.Id_prestamo}</h2>${etiquetaEstado(p.estado)}</div>
          ${boton("Cerrar", "cerrar-ventana", { clase: "btn secundario" })}
        </div>

        <div class="datos-prestamo">
          <div><span>Profesor</span><strong>${p.Profesor}</strong></div>
          <div><span>Registró</span><strong>${p.Usuario}</strong></div>
          <div><span>Turno</span><strong>${p.turno}</strong></div>
          <div><span>Retiro</span><strong>${formatoFecha(p.Fecha_hora_prestamo)}</strong></div>
          <div><span>Límite</span><strong>${formatoFecha(p.Fecha_limite_devolucion)}</strong></div>
          <div><span>Devolvió</span><strong>${total.devueltas} de ${total.pedidas}</strong></div>
        </div>

        <h3>Herramientas del pedido</h3>
        <div class="tabla-contenedor">${tabla(titulos, filas)}</div>

        ${formularioHerramientas}

        <p id="mensajeVentana" class="vacio"></p>

        ${botonesPrestamo}

        <h3>Historia del pedido</h3>
        <ul class="historia">
          ${p.historia.slice().reverse().map((m) => html`<li><span>${formatoFecha(m.Fecha_hora)}</span> ${m.Motivo.replace(/ #\d+$/, "")}: ${m.Cantidad} ${m.Nombre_herramienta} · ${m.Usuario}</li>`)}
        </ul>
      </div>`;

    $("capaVentana").classList.add("abierta");
  }

  function botonesDe(modo) {
    if (modo === "devolver") {
      return html`${boton("Confirmar devolución", "confirmar-devolucion")}
        ${boton("Devolvió todo", "devolver-todo", { clase: "btn secundario" })}
        ${boton("Cancelar", "modo-ver", { clase: "btn secundario" })}`;
    }

    if (modo === "editar") {
      return html`${boton("Listo", "modo-ver")}`;
    }

    return html`${boton("Registrar devolución", "modo-devolver")}
      ${boton("Editar", "modo-editar", { clase: "btn secundario" })}`;
  }

  //lee los campos de la tabla de devolución
  function leerDevolucion() {
    const lineas = {};

    document.querySelectorAll("[data-devolucion]").forEach((campo) => {
      const id = campo.dataset.ejemplar;
      lineas[id] = lineas[id] || { Id_ejemplar: Number(id), bien: 0, rotas: 0 };
      lineas[id][campo.dataset.devolucion] = parseInt(campo.value, 10) || 0;
    });

    return Object.values(lineas);
  }

  registrarAcciones({
    "abrir-prestamo": (datos) => abrir(datos.id),
    "devolver-prestamo": (datos) => abrir(datos.id, "devolver"),
    "editar-prestamo": (datos) => abrir(datos.id, "editar"),
    "cerrar-ventana": cerrar,
    "modo-ver": () => cambiarModo("ver"),
    "modo-devolver": () => cambiarModo("devolver"),
    "modo-editar": () => cambiarModo("editar"),

    //los equipos individuales van de a uno
    "ajustar-cantidad-extra": () => {
      const elegido = $("ejemplarExtra").selectedOptions[0];
      if (elegido && elegido.dataset.individual === "si") {
        $("cantidadExtra").value = 1;
      }
    },

    "devolver-todo": () => {
      document.querySelectorAll('[data-devolucion="bien"]').forEach((c) => { c.value = c.dataset.max; });
    },

    "confirmar-devolucion": () => conAviso(async () => {
      await Api.prestamos.registrarDevolucion(abierta.id, leerDevolucion());
      abierta.modo = "ver";
      await despuesDeCambiar();
    }, "mensajeVentana"),

    "agregar-al-pedido": () => conAviso(async () => {
      await Api.prestamos.agregarHerramienta(abierta.id, Number($("ejemplarExtra").value), parseInt($("cantidadExtra").value, 10));
      await despuesDeCambiar();
    }, "mensajeVentana")
  });

  //click en el fondo cierra la ventana
  document.addEventListener("click", (e) => { if (e.target.id === "capaVentana") cerrar(); });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape" && abierta) cerrar(); });

  return { abrir, cerrar };
})();

//texto de un equipo para las listas: { valor, texto }
function textoDeEjemplar(e) {
  let texto = e.Nombre;
  if (!e.Individual) {
    texto = e.Nombre + " (" + e.Prestable + " disp.)";
  }
  return { valor: e.Id_ejemplar, texto: texto };
}

//Pantalla Préstamos
//el retiro y el límite los pone el servidor

const VistaPrestamos = (() => {
  let ejemplares = [];
  let carrito = []; // [{ Id_ejemplar, cantidad }]

  async function mostrar() {
    const profesores = await Api.profesores();
    const nombresProfesores = profesores.map((p) => `${p.Apellido}, ${p.Nombre}`);

    $("contenido").innerHTML = html`
      <h2>Préstamos</h2>
      <div class="resumen" id="resumen"></div>

      <div class="dos-columnas">
        <div class="tarjeta">
          <h3>Nuevo préstamo</h3>
          <div class="fila">
            <label>Profesor responsable
              <input id="profesor" list="listaProfesores" placeholder="Apellido, Nombre" autocomplete="off">
              <datalist id="listaProfesores">${opciones(nombresProfesores)}</datalist>
              <small>Elegí uno de la lista o escribí uno nuevo como "Apellido, Nombre".</small>
            </label>
          </div>

          <div class="fila fila-herramienta">
            <label>Herramienta <select id="herramienta" data-al-cambiar="ajustar-cantidad"></select></label>
            <label>Cantidad <input type="number" id="cantidad" min="1" value="1"></label>
            ${boton("Agregar", "agregar-al-carrito", { clase: "btn secundario" })}
          </div>

          <div id="lista"></div>
          <p>${boton("Confirmar préstamo", "confirmar-prestamo")}</p>
          <p id="mensaje" class="vacio"></p>
          <small class="nota">El retiro se registra al confirmar. La devolución límite es a las ${CONFIG.horaLimite}.</small>
        </div>

        <div class="tarjeta">
          <h3>Prestadas ahora</h3>
          <p class="vacio">Tocá un préstamo para ver todo el pedido.</p>
          <div id="listaPrestamos"></div>
        </div>
      </div>`;

    dibujarCarrito();
    await refrescar();
  }

  //actualiza números, lista y stock del selector
  async function refrescar() {
    if (!$("listaPrestamos")) return;

    const abiertos = await Api.prestamos.listar({ abiertos: true, todos: true });
    const resumen = await Api.resumen();
    const lista = await Api.ejemplares.listar();
    ejemplares = lista.filter((e) => e.Prestable > 0);

    $("resumen").innerHTML = html`
      ${dato("Prestados ahora", resumen.prestadosAhora)}
      ${dato("Vencidos", resumen.vencidos, resumen.vencidos > 0)}
      ${dato("Para reponer", resumen.paraReponer, resumen.paraReponer > 0)}`;

    //vencidos primero
    const ordenados = abiertos.filas.sort(function (a, b) {
      if (a.estado === "Vencido" && b.estado !== "Vencido") {
        return -1;
      }
      if (b.estado === "Vencido" && a.estado !== "Vencido") {
        return 1;
      }
      return 0;
    });

    if (ordenados.length > 0) {
      $("listaPrestamos").innerHTML = html`${ordenados.map(tarjetaPrestamo)}`;
    } else {
      $("listaPrestamos").innerHTML = html`<p class="vacio">No hay herramientas prestadas.</p>`;
    }

    const elegida = $("herramienta").value;
    $("herramienta").innerHTML = opciones(ejemplares.map(textoDeEjemplar), elegida);
  }

  function dato(texto, numero, alerta) {
    let clase = "";
    if (alerta) {
      clase = "alerta";
    }
    return html`<div class="dato ${clase}"><span>${texto}</span><strong>${numero}</strong></div>`;
  }

  function tarjetaPrestamo(p) {
    const sinDevolver = p.items.filter((i) => i.pendientes > 0);
    const total = totales(p);
    let claseEstado = "";
    if (p.estado === "Vencido") {
      claseEstado = "vencido";
    }

    return html`
      <div class="prestamo clic ${claseEstado}" data-accion="abrir-prestamo" data-id="${p.Id_prestamo}">
        <strong>#${p.Id_prestamo} · ${p.Profesor}</strong> ${etiquetaEstado(p.estado)}
        <br><small>Retiró ${formatoFecha(p.Fecha_hora_prestamo)} · Límite ${formatoFecha(p.Fecha_limite_devolucion)} · ${p.Usuario}</small>
        <p class="progreso">Devolvió ${total.devueltas} de ${total.pedidas}</p>
        <ul>${sinDevolver.map((i) => html`<li>🔴 ${i.Nombre} x ${i.pendientes} sin devolver</li>`)}</ul>
        ${boton("Registrar devolución", "devolver-prestamo", { clase: "mini positivo", id: p.Id_prestamo })}
        ${boton("Editar", "editar-prestamo", { clase: "mini", id: p.Id_prestamo })}
      </div>`;
  }


  function buscarEjemplar(id) {
    return ejemplares.find((ejemplar) => ejemplar.Id_ejemplar === Number(id));
  }

  function dibujarCarrito() {
    const filas = carrito.map((linea, posicion) => {
      const ejemplar = buscarEjemplar(linea.Id_ejemplar);
      let nombre = "";
      if (ejemplar) {
        nombre = ejemplar.Nombre;
      }
      return [
        nombre,
        linea.cantidad,
        boton("Quitar", "quitar-del-carrito", { clase: "enlace", posicion: posicion })
      ];
    });

    if (carrito.length > 0) {
      $("lista").innerHTML = tabla(["Herramienta", "Cant.", ""], filas);
    } else {
      $("lista").innerHTML = html`<p class="vacio">Todavía no agregaste herramientas.</p>`;
    }
  }

  function agregarAlCarrito() {
    const e = buscarEjemplar($("herramienta").value);
    const cantidad = parseInt($("cantidad").value, 10);
    if (!e) {
      mostrarMensaje("No hay herramientas para elegir.");
      return;
    }

    const yaAgregada = carrito.find((linea) => linea.Id_ejemplar === e.Id_ejemplar);
    let enLista = 0;
    if (yaAgregada) {
      enLista = yaAgregada.cantidad;
    }
    if (!(cantidad >= 1) || cantidad + enLista > e.Prestable) {
      let textoExtra = "";
      if (enLista > 0) {
        textoExtra = " (ya agregaste " + enLista + ")";
      }
      return mostrarMensaje("Solo hay " + e.Prestable + " disponibles de " + e.Nombre + textoExtra + ".");
    }

    if (yaAgregada) {
      yaAgregada.cantidad += cantidad;
    }
    else carrito.push({ Id_ejemplar: e.Id_ejemplar, cantidad });

    mostrarMensaje("");
    dibujarCarrito();
  }

  async function confirmar() {
    await conAviso(async () => {
      await Api.prestamos.crear({ profesor: $("profesor").value, items: carrito });
      carrito = [];
      await mostrar();
      await actualizarAvisos();
    });
  }

  registrarAcciones({
    "agregar-al-carrito": agregarAlCarrito,
    "quitar-del-carrito": (datos) => { carrito.splice(Number(datos.posicion), 1); dibujarCarrito(); },
    "confirmar-prestamo": confirmar,
    // los equipos individuales van de a uno
    "ajustar-cantidad": () => {
      const ejemplar = buscarEjemplar($("herramienta").value);
      if (ejemplar && ejemplar.Individual) {
        $("cantidad").value = 1;
      }
    }
  });

  return { mostrar, refrescar };
})();

//panel del pañol: Historial y arranque

"use strict";

//Historial
// pestañas: préstamos (una línea cada uno) y movimientos de stock

const VistaHistorial = (() => {
  const POR_PAGINA = 50;
  let pestana = "prestamos";
  let limite = POR_PAGINA;

  async function mostrar() {
    let clasePrestamos = "";
    let claseStock = "";
    if (pestana === "prestamos") {
      clasePrestamos = "activa";
    }
    if (pestana === "stock") {
      claseStock = "activa";
    }

    $("contenido").innerHTML = html`
      <h2>Historial</h2>
      <div class="pestanas">
        ${boton("Préstamos", "historial-pestana", { clase: clasePrestamos, nombre: "prestamos" })}
        ${boton("Movimientos de stock", "historial-pestana", { clase: claseStock, nombre: "stock" })}
      </div>
      <div id="filtrosHistorial"></div>
      <div class="tarjeta">
        <p id="cuentaHistorial" class="vacio"></p>
        <div id="resultadosHistorial"></div>
        <p id="verMas"></p>
      </div>`;

    if (pestana === "prestamos") {
      $("filtrosHistorial").innerHTML = await filtrosDePrestamos();
    } else {
      $("filtrosHistorial").innerHTML = filtrosDeStock();
    }
    await filtrar();
  }

  async function filtrosDePrestamos() {
    const profesores = await Api.profesores();
    const turnos = CONFIG.turnos.map((t) => t.nombre);
    turnos.push("Fuera de turno");
    const estados = ["Activo", "Vencido", "Finalizado", "Finalizado con roturas"];
    const todos = html`<option value="">Todos</option>`;

    return html`
      <div class="filtros">
        <label>Buscar
          <input id="hTexto" type="search" placeholder="Profesor, herramienta o N°..." data-al-cambiar="historial-filtrar">
        </label>
        <label>Estado <select id="hEstado" data-al-cambiar="historial-filtrar">${todos}${opciones(estados)}</select></label>
        <label>Profesor
          <select id="hProfesor" data-al-cambiar="historial-filtrar">
            ${todos}${opciones(profesores.map((p) => ({ valor: p.Id_profesor, texto: `${p.Apellido}, ${p.Nombre}` })))}
          </select>
        </label>
        <label>Turno <select id="hTurno" data-al-cambiar="historial-filtrar">${todos}${opciones(turnos)}</select></label>
        <label>Retirado desde <input id="hDesde" type="date" data-al-cambiar="historial-filtrar"></label>
        <label>Retirado hasta <input id="hHasta" type="date" data-al-cambiar="historial-filtrar"></label>
        ${boton("Limpiar filtros", "historial-limpiar", { clase: "btn secundario" })}
      </div>`;
  }

  function filtrosDeStock() {
    return html`
      <div class="filtros">
        <label>Buscar
          <input id="sTexto" type="search" placeholder="Herramienta o detalle..." data-al-cambiar="historial-filtrar">
        </label>
        <label>Movimiento
          <select id="sTipo" data-al-cambiar="historial-filtrar">
            <option value="">Todos</option>${opciones(["Egreso", "Ingreso", "Ajuste"])}
          </select>
        </label>
        ${boton("Limpiar filtros", "historial-limpiar", { clase: "btn secundario" })}
      </div>`;
  }

  async function filtrar() {
    await conAviso(async () => {
      if (pestana === "prestamos") {
        await filtrarPrestamos();
      }
      else await filtrarStock();
    }, "cuentaHistorial");
  }

  async function filtrarPrestamos() {
    const respuesta = await Api.prestamos.listar({
      texto: $("hTexto").value,
      estado: $("hEstado").value,
      profesor: $("hProfesor").value,
      turno: $("hTurno").value,
      desde: $("hDesde").value,
      hasta: $("hHasta").value,
      limite
    });
    const filas = respuesta.filas;
    const total = respuesta.total;

    const filasTabla = filas.map((prestamo) => {
      const totalPrestamo = totales(prestamo);
      return {
        accion: "abrir-prestamo",
        id: prestamo.Id_prestamo,
        celdas: [
          "#" + prestamo.Id_prestamo,
          formatoFecha(prestamo.Fecha_hora_prestamo),
          prestamo.turno,
          prestamo.Profesor,
          prestamo.Usuario,
          `${totalPrestamo.pedidas} pedidas · devolvió ${totalPrestamo.devueltas}`,
          etiquetaEstado(prestamo.estado)
        ]
      };
    });

    if (filas.length > 0) {
      $("resultadosHistorial").innerHTML = html`<div class="tabla-contenedor">${tabla(
        ["N°", "Retiro", "Turno", "Profesor", "Registró", "Herramientas", "Estado"],
        filasTabla
      )}</div>`;
    } else {
      $("resultadosHistorial").innerHTML = html`<p class="vacio">No hay préstamos con esos filtros.</p>`;
    }

    mostrarCuenta(filas.length, total, "préstamos");
  }

  async function filtrarStock() {
    const respuesta = await Api.movimientos.listar({
      texto: $("sTexto").value,
      tipo: $("sTipo").value,
      limite
    });
    const filas = respuesta.filas;
    const total = respuesta.total;

    const filasTabla = filas.map((m) => {
      let enlacePrestamo = "";
      if (m.Id_prestamo) {
        enlacePrestamo = boton("Ver préstamo", "abrir-prestamo", { clase: "enlace", id: m.Id_prestamo });
      }
      return [
        formatoFecha(m.Fecha_hora),
        m.turno,
        etiqueta(m.Tipo_movimiento),
        m.Nombre_herramienta,
        m.Cantidad,
        html`${m.Motivo} ${enlacePrestamo}`,
        m.Usuario
      ];
    });

    if (filas.length > 0) {
      $("resultadosHistorial").innerHTML = html`<div class="tabla-contenedor">${tabla(
        ["Fecha", "Turno", "Movimiento", "Herramienta", "Cant.", "Detalle", "Registró"],
        filasTabla
      )}</div>`;
    } else {
      $("resultadosHistorial").innerHTML = html`<p class="vacio">No hay movimientos con esos filtros.</p>`;
    }

    mostrarCuenta(filas.length, total, "movimientos");
  }

  function mostrarCuenta(mostrados, total, nombre) {
    $("cuentaHistorial").textContent = `Mostrando ${mostrados} de ${total} ${nombre}`;
    if (mostrados < total) {
      $("verMas").innerHTML = boton("Ver más", "historial-ver-mas", { clase: "btn secundario" });
    } else {
      $("verMas").innerHTML = "";
    }
  }

  const filtrarDesdeCero = conEspera(() => { limite = POR_PAGINA; filtrar(); }, 150);

  registrarAcciones({
    "historial-pestana": (datos) => { pestana = datos.nombre; limite = POR_PAGINA; mostrar(); },
    "historial-filtrar": filtrarDesdeCero,
    "historial-ver-mas": () => { limite += POR_PAGINA; filtrar(); },
    "historial-limpiar": () => { limite = POR_PAGINA; mostrar(); }
  });

  // al cambiar algo en la ventana se vuelve a pedir la lista
  return { mostrar, refrescar: filtrar };
})();

//Arranque

const PANTALLAS = {
  prestamos: VistaPrestamos,
  inventario: VistaInventario,
  historial: VistaHistorial,
  personal: VistaPersonal
};

let pantallaActual = "prestamos";

async function mostrarSeccion(nombre) {
  pantallaActual = nombre;

  VentanaPrestamo.cerrar();
  $("menuLateral").classList.remove("abierto");

  document.querySelectorAll(".menu-lateral .items button").forEach((b) => {
    b.classList.toggle("activo", b.dataset.seccion === nombre);
  });

  try {
    await PANTALLAS[nombre].mostrar();
    await actualizarAvisos();
  } catch (error) {
    console.error(error);
    if (error.esNegocio === true) {
      $("contenido").textContent = error.message;
    } else {
      $("contenido").textContent = "Ocurrió un error inesperado. Probá de nuevo.";
    }
  }
}

//redibuja la pantalla de atrás
async function refrescarPantalla() {
  const pantalla = PANTALLAS[pantallaActual];
  if (pantalla.refrescar) {
    await pantalla.refrescar();
  }
  await actualizarAvisos();
}

async function actualizarAvisos() {
  const resumen = await Api.resumen();
  const numeros = { prestamos: resumen.vencidos, inventario: resumen.paraReponer };

  const nombres = Object.keys(numeros);
  for (let i = 0; i < nombres.length; i++) {
    const nombre = nombres[i];
    const cantidad = numeros[nombre];
    const aviso = $("aviso-" + nombre);
    aviso.textContent = cantidad;
    aviso.classList.toggle("visible", cantidad > 0);
  }
}

async function cerrarSesion() {
  try { await Api.cerrarSesion(); } catch (error) { /* igual se vuelve al login */ }
  window.location.href = "index.html";
}

registrarAcciones({
  "ir": (datos) => mostrarSeccion(datos.seccion),
  "menu": () => $("menuLateral").classList.toggle("abierto"),
  "cerrar-sesion": cerrarSesion
});

async function arrancar() {
  try {
    sesion = await Api.sesion();
    const config = await Api.configuracion();

    CONFIG.horaLimite = config.hora_limite;
    CONFIG.turnos = config.turnos;
    CONFIG.estadosEjemplar = config.estados_ejemplar;
  } catch (error) {
    // sin sesión, pedir() ya manda al login
    $("contenido").textContent = error.message;
    return;
  }

  $("usuario").textContent = sesion.nombre_completo;
  $("inicial").textContent = sesion.nombre_completo.charAt(0).toUpperCase();
  $("botonPersonal").hidden = !sesion.es_admin;

  conectarEventos();
  mostrarSeccion("prestamos");
}

arrancar();

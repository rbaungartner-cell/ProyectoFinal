
"use strict";

const API_URL = "api/index.php";
const CONFIG = { horaLimite: "", turnos: [], estadosEjemplar: [] };

const TEXTO_ESTADO = {
  "Disponible": "Disponible",
  "Prestada": "Prestada",
  "Faltante": "Faltante",
  "En reparacion": "Fuera de servicio / en reparación",
  "Dada de baja": "Dada de baja"
};

function ErrorNegocio(mensaje) {
  const error = new Error(mensaje);
  error.esNegocio = true;
  return error;
}
let sesion = null;

function Crudo(texto) {
  this.texto = texto;
}

Crudo.prototype.toString = function () {
  return this.texto;
};

function escapar(texto) {
  const reemplazos = {
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;"
  };

  return String(texto).replace(/[&<>"']/g, function (caracter) {
    return reemplazos[caracter];
  });
}

function convertir(valor) {
  if (valor instanceof Crudo) {
    return valor.texto;
  }

  if (Array.isArray(valor)) {
    let resultado = "";
    for (let i = 0; i < valor.length; i++) {
      resultado += convertir(valor[i]);
    }
    return resultado;
  }

  if (valor === null || valor === undefined || valor === false) {
    return "";
  }

  return escapar(valor);
}

function html(cadenas) {
  let salida = cadenas[0];

  for (let i = 1; i < arguments.length; i++) {
    salida += convertir(arguments[i]);
    salida += cadenas[i];
  }

  return new Crudo(salida);
}

function crudo(texto) {
  return new Crudo(texto);
}

function $(id) {
  return document.getElementById(id);
}

function dos(numero) {
  return String(numero).padStart(2, "0");
}

function formatoFecha(fecha) {
  const dato = new Date(fecha);
  return dos(dato.getDate()) + "/" + dos(dato.getMonth() + 1) + "/" + dato.getFullYear() + " " + dos(dato.getHours()) + ":" + dos(dato.getMinutes());
}

function textoTurno(nombre) {
  for (let i = 0; i < CONFIG.turnos.length; i++) {
    const turno = CONFIG.turnos[i];
    if (turno.nombre === nombre) {
      return nombre + " (" + turno.desde + " a " + turno.hasta + ")";
    }
  }

  return nombre;
}

function etiqueta(texto, color) {
  if (color === undefined) {
    color = "";
  }
  return html`<span class="etiqueta ${color}">${texto}</span>`;
}

const COLOR_ESTADO = {
  "Activo": "verde",
  "Vencido": "roja",
  "Finalizado": "verde",
  "Finalizado con roturas": "amarilla"
};

function etiquetaEstado(estado) {
  return etiqueta(estado, COLOR_ESTADO[estado]);
}

function totales(prestamo) {
  let pedidas = 0;
  let faltan = 0;

  for (let i = 0; i < prestamo.items.length; i++) {
    pedidas += prestamo.items[i].pedidas;
    faltan += prestamo.items[i].pendientes;
  }

  return {
    pedidas: pedidas,
    faltan: faltan,
    devueltas: pedidas - faltan
  };
}

function boton(texto, accion, datos) {
  if (datos === undefined) {
    datos = {};
  }

  let clase = "btn";
  if (datos.clase !== undefined) {
    clase = datos.clase;
  }

  let atributos = "";
  for (const nombre in datos) {
    if (nombre !== "clase") {
      atributos += " data-" + nombre + '="' + escapar(datos[nombre]) + '"';
    }
  }

  return crudo('<button type="button" class="' + clase + '" data-accion="' + escapar(accion) + '"' + atributos + '>' + convertir(texto) + '</button>');
}

function opciones(lista, elegido) {
  let resultado = "";

  for (let i = 0; i < lista.length; i++) {
    let valor;
    let texto;

    if (typeof lista[i] === "object") {
      valor = lista[i].valor;
      texto = lista[i].texto;
    } else {
      valor = lista[i];
      texto = lista[i];
    }

    let seleccionado = "";
    if (valor == elegido) {
      seleccionado = " selected";
    }

    resultado += html`<option value="${valor}"${crudo(seleccionado)}>${texto}</option>`;
  }

  return crudo(resultado);
}

function tabla(titulos, filas) {
  let encabezados = "";
  for (let i = 0; i < titulos.length; i++) {
    encabezados += html`<th>${titulos[i]}</th>`;
  }

  let cuerpo = "";
  for (let i = 0; i < filas.length; i++) {
    let celdas;
    let accion = "";
    let id = "";

    if (Array.isArray(filas[i])) {
      celdas = filas[i];
    } else {
      celdas = filas[i].celdas;
      accion = filas[i].accion;
      id = filas[i].id;
    }

    let atributos = "";
    if (accion) {
      atributos = crudo(' class="clic" data-accion="' + escapar(accion) + '" data-id="' + escapar(id) + '"');
    }

    let columnas = "";
    for (let j = 0; j < celdas.length; j++) {
      columnas += html`<td>${celdas[j]}</td>`;
    }

    cuerpo += html`<tr${atributos}>${crudo(columnas)}</tr>`;
  }

  return html`<table><thead><tr>${crudo(encabezados)}</tr></thead><tbody>${crudo(cuerpo)}</tbody></table>`;
}

function mostrarMensaje(texto, idMensaje) {
  if (idMensaje === undefined) {
    idMensaje = "mensaje";
  }
  const elemento = $(idMensaje);
  if (elemento) {
    elemento.textContent = texto;
  }
}

async function conAviso(tarea, idMensaje) {
  if (idMensaje === undefined) {
    idMensaje = "mensaje";
  }

  try {
    return await tarea();
  } catch (error) {
    if (error.esNegocio === true) {
      mostrarMensaje(error.message, idMensaje);
    } else {
      console.error(error);
      mostrarMensaje("Ocurrió un error inesperado. Probá de nuevo.", idMensaje);
    }
  }
}

function conEspera(funcion, milisegundos) {
  if (milisegundos === undefined) {
    milisegundos = 200;
  }
  let temporizador;

  return function () {
    const argumentos = arguments;
    clearTimeout(temporizador);
    temporizador = setTimeout(function () {
      funcion.apply(null, argumentos);
    }, milisegundos);
  };
}

const Acciones = {};

function registrarAcciones(mapa) {
  Object.assign(Acciones, mapa);
}

function conectarEventos() {
  document.addEventListener("click", function (evento) {
    const elemento = evento.target.closest("[data-accion]");
    if (elemento && Acciones[elemento.dataset.accion]) {
      Acciones[elemento.dataset.accion](elemento.dataset, elemento);
    }
  });

  document.addEventListener("input", function (evento) {
    const elemento = evento.target.closest("[data-al-cambiar]");
    if (elemento && Acciones[elemento.dataset.alCambiar]) {
      Acciones[elemento.dataset.alCambiar](elemento.dataset, elemento);
    }
  });
}

async function pedir(metodo, ruta, cuerpo) {
  const opcionesPedido = { method: metodo, headers: {} };

  if (cuerpo !== undefined) {
    opcionesPedido.headers["Content-Type"] = "application/json";
    opcionesPedido.body = JSON.stringify(cuerpo);
  }

  let respuesta;
  try {
    respuesta = await fetch(API_URL + "/" + ruta, opcionesPedido);
  } catch (error) {
    throw ErrorNegocio("No se pudo conectar con el servidor. Revisá que Apache y MySQL estén encendidos en XAMPP.");
  }

  if (respuesta.status === 401) {
    window.location.replace("index.html");
    throw ErrorNegocio("La sesión se cerró. Ingresá de nuevo.");
  }

  let datos = {};
  try {
    datos = await respuesta.json();
  } catch (error) {
    datos = {};
  }

  if (!respuesta.ok) {
    let mensaje = "Ocurrió un error inesperado.";
    if (datos.mensaje) {
      mensaje = datos.mensaje;
    }
    throw ErrorNegocio(mensaje);
  }

  return datos;
}

function consulta(filtros) {
  if (filtros === undefined) {
    filtros = {};
  }

  const parametros = new URLSearchParams();

  for (const nombre in filtros) {
    const valor = filtros[nombre];

    if (valor === "" || valor === undefined || valor === null || valor === false) {
      continue;
    }

    if (valor === true) {
      parametros.append(nombre, 1);
    } else {
      parametros.append(nombre, valor);
    }
  }

  if (parametros.toString() === "") {
    return "";
  }
  return "?" + parametros.toString();
}

const Api = {
  configuracion: function () { return pedir("GET", "configuracion"); },
  sesion: function () { return pedir("GET", "sesion"); },
  cerrarSesion: function () { return pedir("POST", "logout"); },
  resumen: function () { return pedir("GET", "resumen"); },
  ubicaciones: function () { return pedir("GET", "ubicaciones"); },
  profesores: function () { return pedir("GET", "profesores"); },
  crearProfesor: function (datos) { return pedir("POST", "profesores", datos); },
  editarProfesor: function (id, datos) { return pedir("PATCH", "profesores/" + id, datos); },
  eliminarProfesor: function (id) { return pedir("DELETE", "profesores/" + id); },

  herramientas: {
    listar: function () { return pedir("GET", "herramientas"); },
    crear: function (datos) { return pedir("POST", "herramientas", datos); },
    reponer: function (id, datos) { return pedir("POST", "herramientas/" + id + "/reposicion", typeof datos === "object" ? datos : { Cantidad: datos }); },
    enviarAReparacion: function (id, cantidad) { return pedir("POST", "herramientas/" + id + "/reparacion", { Cantidad: cantidad }); },
    devolverDeReparacion: function (id, cantidad) {
    return pedir("POST", "herramientas/" + id + "/reparacion-devolucion", { Cantidad: cantidad });},
    darDeBaja: function (id, cantidad) { return pedir("POST", "herramientas/" + id + "/baja", { Cantidad: cantidad }); },
    eliminar: function (id) { return pedir("DELETE", "herramientas/" + id); },
    editar: function (id, datos) { return pedir("PATCH", "herramientas/" + id, datos); }
  },

  ejemplares: {
    listar: function () { return pedir("GET", "ejemplares"); },
    cambiarEstado: function (id, estado) { return pedir("PATCH", "ejemplares/" + id, { Estado_actual: estado }); }
  },

  prestamos: {
    listar: function (filtros) { return pedir("GET", "prestamos" + consulta(filtros)); },
    obtener: function (id) { return pedir("GET", "prestamos/" + id); },
    crear: function (datos) { return pedir("POST", "prestamos", datos); },
    registrarDevolucion: function (id, lineas) { return pedir("POST", "prestamos/" + id + "/devoluciones", { lineas: lineas }); },
    agregarHerramienta: function (id, idEjemplar, cantidad) {
      const item = idEjemplar < 0 ? { Id_herramienta: Math.abs(idEjemplar), cantidad: cantidad } : { Id_ejemplar: idEjemplar, cantidad: cantidad };
      return pedir("POST", "prestamos/" + id + "/herramientas", item);
    }
  },

  movimientos: {
    listar: function (filtros) { return pedir("GET", "movimientos" + consulta(filtros)); }
  },

  personal: {
    listar: function () { return pedir("GET", "personal"); },
    agregar: function (datos) { return pedir("POST", "personal", datos); },
    eliminar: function (dni) { return pedir("DELETE", "personal/" + encodeURIComponent(dni)); },
    editar: function (dni, datos) { return pedir("PATCH", "personal/" + encodeURIComponent(dni), datos); }
  }
};

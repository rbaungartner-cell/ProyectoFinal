// Inicio de sesión.

const API_URL = "api/index.php";
const formLogin = document.getElementById("formLogin");
const errorLogin = document.getElementById("errorLogin");
const campoClave = document.getElementById("claveLogin");
const botonVer = document.getElementById("verClave");

// Si ya hay una sesión abierta, entramos al panel.
fetch(API_URL + "/sesion")
  .then(function (respuesta) {
    if (respuesta.ok) {
      window.location.replace("panel.html");
    }
  })
  .catch(function () {
    // Si no hay sesión, se queda en el login.
  });

formLogin.addEventListener("submit", async function (evento) {
  evento.preventDefault();
  errorLogin.textContent = "";

  try {
    const respuesta = await fetch(API_URL + "/login", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        usuario: document.getElementById("usuarioLogin").value.trim(),
        password: campoClave.value
      })
    });

    if (respuesta.ok) {
      window.location.href = "panel.html";
      return;
    }

    let datos = {};
    try {
      datos = await respuesta.json();
    } catch (error) {
      datos = {};
    }

    if (datos.mensaje) {
      errorLogin.textContent = datos.mensaje;
    } else {
      errorLogin.textContent = "No se pudo ingresar. Probá de nuevo.";
    }

    campoClave.value = "";
    campoClave.focus();
  } catch (error) {
    errorLogin.textContent = "No se pudo conectar con el servidor. Revisá que Apache y MySQL estén encendidos en XAMPP.";
  }
});

botonVer.addEventListener("click", function () {
  if (campoClave.type === "password") {
    campoClave.type = "text";
    botonVer.textContent = "Ocultar";
  } else {
    campoClave.type = "password";
    botonVer.textContent = "Ver";
  }
});

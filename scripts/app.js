(function () {
  "use strict";

  // ---------- Cliente de la API ----------
  // Todas las llamadas van a api/ con la sesión de PHP (misma cookie).
  // El prefijo sale de data-root del <body>: "./" en la portada, "../" en
  // las páginas de subdirectorios.
  const apiRoot = (document.body.dataset.root || "../") + "api/";
  async function api(path, options) {
    const url = path.indexOf("api/") === 0 ? apiRoot + path.slice(4) : path;
    const init = Object.assign({ credentials: "same-origin" }, options || {});
    init.headers = Object.assign({ Accept: "application/json" }, init.headers || {});
    if (init.body && typeof init.body === "object" && !(init.body instanceof FormData)) {
      init.headers["Content-Type"] = "application/json";
      init.body = JSON.stringify(init.body);
    }
    const res = await fetch(url, init);
    const data = await res.json().catch(function () { return { ok: false, error: "No se pudo conectar con el servidor. Revisa que Apache y MySQL estén corriendo en XAMPP." }; });
    if (!res.ok || data.ok === false) throw new Error(data.error || "Error del servidor.");
    return data;
  }

  // ---------- Sesión ----------
  let sessionCache = null;
  async function getSession() {
    if (sessionCache === null) {
      try {
        const data = await api("api/auth/sesion.php");
        sessionCache = data.usuario;
      } catch (e) {
        sessionCache = false;
      }
    }
    return sessionCache || null;
  }
  async function logout() {
    try { await api("api/auth/logout.php", { method: "POST", body: {} }); } catch (e) { /* aunque falle, se limpia la vista */ }
    sessionCache = null;
    location.href = (document.body.dataset.root || "../");
  }

  // ---------- Productos (base de datos) ----------
  async function getProducts(filters) {
    const params = new URLSearchParams();
    (filters || {}).q && params.set("q", filters.q);
    (filters || {}).categoria && params.set("categoria", filters.categoria);
    (filters || {}).color && params.set("color", filters.color);
    (filters || {}).precio_max && params.set("precio_max", filters.precio_max);
    if (filters && filters.ofertas) params.set("ofertas", "1");
    const data = await api("api/productos.php" + (params.toString() ? "?" + params.toString() : ""));
    return data.productos;
  }

  // ---------- Carrito (base de datos) ----------
  async function getCart() {
    const data = await api("api/carrito.php");
    return data;
  }
  function setCartBadge(cantidad) {
    document.querySelectorAll("[data-cart-count]").forEach(function (element) {
      element.textContent = Number(cantidad) || 0;
    });
  }
  async function addToCart(codigo, cantidad) {
    const data = await api("api/carrito.php", { method: "POST", body: { codigo: codigo, cantidad: cantidad || 1 } });
    setCartBadge(data.cantidad);
    return data;
  }
  async function setCartQty(codigo, cantidad) {
    const data = await api("api/carrito.php", { method: "PATCH", body: { codigo: codigo, cantidad: cantidad } });
    setCartBadge(data.cantidad);
    return data;
  }
  async function removeFromCart(codigo) {
    const data = await api("api/carrito.php?codigo=" + encodeURIComponent(codigo), { method: "DELETE" });
    setCartBadge(data.cantidad);
    return data;
  }
  async function clearCart() {
    const data = await api("api/carrito.php?accion=vaciar", { method: "DELETE" });
    setCartBadge(0);
    return data;
  }

  const money = function (value) { return "$" + Number(value).toFixed(2) + " MXN"; };
  const escapeHtml = function (value) {
    return String(value).replace(/[&<>"']/g, function (char) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[char];
    });
  };

  async function updateCartBadge() {
    try {
      const cart = await getCart();
      setCartBadge(cart.cantidad);
    } catch (e) {
      setCartBadge(0);
    }
  }

  async function renderChrome() {
    const root = document.body.dataset.root || "../";
    const nav = document.querySelector("[data-site-nav]");
    if (nav) {
      nav.innerHTML = '<div class="encabezado-proyecto sticky-top"><nav class="navbar navbar-expand-lg navbar-dark"><div class="container">' +
        '<div class="navbar-brand d-flex align-items-center gap-3"><a href="https://www.ipn.mx/"><img src="' + root + 'imgs/LogoIPNBlanco.png" alt="Instituto Politécnico Nacional" class="logo-ipn"></a>' +
        '<a class="marca-ipn link-navbar" href="https://www.ipn.mx/"><span class="marca-ipn-linea1">Instituto</span><span class="marca-ipn-linea2">Politécnico Nacional</span></a><span class="divisor-marca"></span>' +
        '<span class="nombre-tienda"><a href="' + root + '" class="link-navbar"><span class="nombre-tienda-linea1">IPN Store</span></a><a href="https://www.escom.ipn.mx/" class="link-navbar"><span class="nombre-tienda-linea2">ESCOM · IPN</span></a></span></div>' +
        '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"><span class="navbar-toggler-icon"></span></button>' +
        '<div class="collapse navbar-collapse" id="menuPrincipal"><ul class="navbar-nav ms-auto"><li class="nav-item"><a class="nav-link" href="' + root + '">Inicio</a></li>' +
        '<li class="nav-item"><a class="nav-link" href="' + root + 'catalogo/">Catálogo</a></li><li class="nav-item"><a class="nav-link" href="' + root + 'carrito/" aria-label="Carrito de compras"><span aria-hidden="true">🛒</span><span class="visually-hidden">Carrito de compras</span> <span class="badge bg-light text-dark" data-cart-count>0</span></a></li><li class="nav-item" data-profile-nav></li><li class="nav-item" data-role-nav></li>' +
        '<li class="nav-item"><a class="nav-link" href="' + root + 'login/" data-session-link>Iniciar sesión</a></li></ul></div></div></nav></div>';
    }
    document.querySelectorAll("[data-site-footer]").forEach(function (footer) {
      footer.innerHTML = '<div class="container d-flex align-items-center justify-content-center gap-3"><img src="' + root + 'imgs/LogoIPN.png" alt="Logotipo del IPN" class="logo-footer"><img src="' + root + 'imgs/escudo_ESCOM.svg" alt="Logotipo de ESCOM" class="logo-footer"><div class="vr custom-vr"></div><div class="text-start"><p class="mb-0 fw-bold">U. A. Tecnologías para el Desarrollo de Aplicaciones Web</p><p class="mb-0 text-muted small">Proyecto: Sistema de Control de Inventario</p></div></div>';
    });
    const session = await getSession();
    updateCartBadge();
    document.querySelectorAll("[data-role-nav]").forEach(function (item) {
      if (!session || session.rol_js === "cliente") { item.innerHTML = ""; return; }
      const isAdmin = session.rol_js === "admin";
      item.innerHTML = '<a class="nav-link" href="' + root + (isAdmin ? "panel-admin/" : "panel-trabajador/") + '">' + (isAdmin ? "Administrador" : "Trabajador") + "</a>";
    });
    document.querySelectorAll("[data-profile-nav]").forEach(function (item) {
      if (!session) { item.innerHTML = ""; return; }
      item.innerHTML = '<a class="nav-link" href="' + root + 'perfil/" title="Ver perfil de ' + escapeHtml(session.nombre || session.correo) + '">Ver perfil</a>';
    });
    document.querySelectorAll("[data-session-link]").forEach(function (link) {
      if (session) {
        link.textContent = "Cerrar sesión";
        link.href = "#";
        link.onclick = function (event) { event.preventDefault(); logout(); };
      }
    });
  }

  const patterns = {
    name: /^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/,
    productName: /^[a-zA-ZáéíóúÁÉÍÓÚñÑ0-9\s=².\-]{3,}$/,
    email: /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/,
    institutionalEmail: /^[a-zA-Z0-9._%+-]+@ipn\.mx$/,
    phone: /^\d{10}$/,
    optionalPhone: /^$|^\d{10}$/,
    code: /^IPN-\d+$/,
    category: /.+/,
    description: /^.{10,}$/s,
    image: /\.(png|jpe?g|gif|svg)$/i,
    optionalImage: /^$|\.(png|jpe?g|gif|svg)$/i,
    price: /^\d+(\.\d{1,2})?$/,
    quantity: /^\d+$/,
    password: /^(?=.*[A-Za-z])(?=.*\d).{8,}$/,
    optionalPassword: /^$|^(?=.*[A-Za-z])(?=.*\d).{8,}$/,
    card: /^\d{16}$/,
    expiry: /^(0[1-9]|1[0-2])\/\d{2}$/,
    cvv: /^\d{3,4}$/,
    address: /^[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ\s.,#-]{8,}$/,
    postalCode: /^\d{5}$/
  };
  function validateForm(form) {
    let valid = true;
    form.querySelectorAll("[data-pattern]").forEach(function (input) {
      if (input.closest(".d-none")) return;
      const pattern = patterns[input.dataset.pattern];
      const field = input.closest(".mb-3, .mb-4, .col-md-6") || input.parentElement;
      const message = field.querySelector(".error-message, .invalid-feedback");
      // El número de tarjeta se escribe con espacios (0000 0000 0000 0000);
      // se quitan antes de validar los 16 dígitos.
      let value = input.value.trim();
      if (input.dataset.pattern === "card") value = value.replace(/\s+/g, "");
      const okay = input.type === "file" && input.dataset.pattern === "optionalImage" && !input.files.length
        ? true
        : Boolean(pattern && pattern.test(value));
      input.classList.toggle("is-invalid", !okay);
      input.classList.toggle("is-valid", okay);
      if (message) message.textContent = okay ? "" : (input.dataset.error || "Dato inválido.");
      valid = okay && valid;
    });
    return valid;
  }
  function bindForms() {
    document.querySelectorAll("form[data-validate]").forEach(function (form) {
      form.addEventListener("submit", function (event) {
        event.preventDefault();
        if (!validateForm(form)) { alert("Por favor, verifica los datos en rojo antes de continuar."); return; }
        if (form.dataset.action) window[form.dataset.action](form);
      });
    });
  }

  window.IPNStore = {
    api: api, getSession: getSession, logout: logout,
    getProducts: getProducts, getCart: getCart,
    addToCart: addToCart, setCartQty: setCartQty, removeFromCart: removeFromCart, clearCart: clearCart,
    money: money, escapeHtml: escapeHtml, validateForm: validateForm, updateCartBadge: updateCartBadge, setCartBadge: setCartBadge
  };
  window.addEventListener("DOMContentLoaded", function () { renderChrome(); bindForms(); });
})();

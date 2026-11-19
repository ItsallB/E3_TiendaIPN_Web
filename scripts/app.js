(function () {
  "use strict";

  const seedProducts = [
    ["IPN-001", "Playera Guinda IPN", "Playera de algodón color guinda.", "Ropa", "Guinda", 476, 50, "ipn1.png", true],
    ["IPN-002", "Sudadera Negra IPN", "Sudadera de algodón para días frescos.", "Ropa", "Negro", 680, 35, "ipn2.png", true],
    ["IPN-003", "Playera de Calaca Chida IPN", "Playera de algodón con estampado.", "Ropa", "Negro", 900, 12, "ipn3.png", true],
    ["IPN-004", "Gorra ESCA Guinda IPN", "Gorra de algodón para días soleados.", "Accesorios", "Guinda", 360, 3, "ipn4.png", true],
    ["IPN-005", "Bolsa ERA IPN", "Totebag de algodón con estampado glitter.", "Accesorios", "Guinda", 150, 25, "ipn5.png", false],
    ["IPN-006", "Playera E=mc² IPN", "Playera con estampado de la ecuación.", "Ropa", "Blanco", 250, 40, "ipn6.png", false],
    ["IPN-007", "Playera Elementos", "Playera con iniciales de elementos.", "Ropa", "Blanco", 250, 20, "ipn7.png", false],
    ["IPN-008", "Playera Ecuación IPN", "Playera con estampado matemático.", "Ropa", "Negro", 250, 15, "ipn8.png", false],
    ["IPN-009", "Sudadera HUÉLUM", "Sudadera de algodón acid wash.", "Ropa", "Gris", 500, 10, "ipn9.png", false],
    ["IPN-010", "Libreta Tapa Dura ESIME", "Libreta con logo de ESIME IPN.", "Papelería", "Azul", 120, 4, "ipn10.png", false],
    ["IPN-011", "Funda de Celular IPN", "Funda de silicona con diseño IPN.", "Accesorios", "Guinda", 180, 18, "ipn11.png", false],
    ["IPN-012", "Playera Burrito Día de Muertos", "Playera de algodón con diseño festivo.", "Ropa", "Negro", 300, 30, "ipn12.png", false],
    ["IPN-013", "Chamarra Universitaria IPN", "Chamarra de algodón con diseño IPN.", "Ropa", "Guinda", 850, 22, "ipn13.png", false],
    ["IPN-014", "Peluche Burrito Politécnico", "Peluche del burrito Politécnico.", "Souvenirs", "Café", 350, 2, "ipn14.png", false],
    ["IPN-015", "Sudadera Verde IPN", "Sudadera de algodón color verde.", "Ropa", "Verde", 600, 45, "ipn15.png", false]
  ].map(function (p) {
    return { id: p[0], name: p[1], description: p[2], category: p[3], color: p[4], price: p[5], stock: p[6], image: p[7], offer: p[8] };
  });

  const getProducts = function () {
    const saved = localStorage.getItem("ipnProducts");
    if (!saved) {
      localStorage.setItem("ipnProducts", JSON.stringify(seedProducts));
      return seedProducts.slice();
    }
    const products = JSON.parse(saved).map(function (product) {
      return Object.assign({}, product, { id: product.id.replace(/^PROD-/, "IPN-") });
    });
    localStorage.setItem("ipnProducts", JSON.stringify(products));
    return products;
  };
  const saveProducts = function (products) { localStorage.setItem("ipnProducts", JSON.stringify(products)); };
  const getCart = function () {
    const cart = JSON.parse(localStorage.getItem("ipnCart") || "[]").map(function (item) {
      return Object.assign({}, item, { id: item.id.replace(/^PROD-/, "IPN-") });
    });
    localStorage.setItem("ipnCart", JSON.stringify(cart));
    return cart;
  };
  const saveCart = function (cart) { localStorage.setItem("ipnCart", JSON.stringify(cart)); updateCartBadge(); };
  const money = function (value) { return "$" + Number(value).toFixed(2) + " MXN"; };
  const escapeHtml = function (value) {
    return String(value).replace(/[&<>"']/g, function (char) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" }[char];
    });
  };

  function updateCartBadge() {
    const count = getCart().reduce(function (sum, item) { return sum + item.quantity; }, 0);
    document.querySelectorAll("[data-cart-count]").forEach(function (element) { element.textContent = count; });
  }

  function renderChrome() {
    const root = document.body.dataset.root || "../";
    const nav = document.querySelector("[data-site-nav]");
    if (nav) {
      nav.innerHTML = '<div class="encabezado-proyecto sticky-top"><nav class="navbar navbar-expand-lg navbar-dark"><div class="container">' +
        '<div class="navbar-brand d-flex align-items-center gap-3"><a href="https://www.ipn.mx/"><img src="' + root + 'imgs/LogoIPNBlanco.png" alt="Instituto Politécnico Nacional" class="logo-ipn"></a>' +
        '<a class="marca-ipn link-navbar" href="https://www.ipn.mx/"><span class="marca-ipn-linea1">Instituto</span><span class="marca-ipn-linea2">Politécnico Nacional</span></a><span class="divisor-marca"></span>' +
        '<span class="nombre-tienda"><a href="' + root + '" class="link-navbar"><span class="nombre-tienda-linea1">IPN Store</span></a><a href="https://www.escom.ipn.mx/" class="link-navbar"><span class="nombre-tienda-linea2">ESCOM · IPN</span></a></span></div>' +
        '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"><span class="navbar-toggler-icon"></span></button>' +
        '<div class="collapse navbar-collapse" id="menuPrincipal"><ul class="navbar-nav ms-auto"><li class="nav-item"><a class="nav-link" href="' + root + '">Inicio</a></li>' +
        '<li class="nav-item"><a class="nav-link" href="' + root + 'catalogo/">Catálogo</a></li><li class="nav-item"><a class="nav-link" href="' + root + 'carrito/" aria-label="Carrito de compras"><span aria-hidden="true">🛒</span><span class="visually-hidden">Carrito de compras</span> <span class="badge bg-light text-dark" data-cart-count>0</span></a></li><li class="nav-item" data-role-nav></li>' +
        '<li class="nav-item"><a class="nav-link" href="' + root + 'login/" data-session-link>Iniciar sesión</a></li></ul></div></div></nav></div>';
    }
    document.querySelectorAll("[data-site-footer]").forEach(function (footer) {
      footer.innerHTML = '<div class="container d-flex align-items-center justify-content-center gap-3"><img src="' + root + 'imgs/LogoIPN.png" alt="Logotipo del IPN" class="logo-footer"><img src="' + root + 'imgs/escudo_ESCOM.svg" alt="Logotipo de ESCOM" class="logo-footer"><div class="vr custom-vr"></div><div class="text-start"><p class="mb-0 fw-bold">U. A. Tecnologías para el Desarrollo de Aplicaciones Web</p><p class="mb-0 text-muted small">Proyecto: Sistema de Control de Inventario</p></div></div>';
    });
    updateCartBadge();
    const session = JSON.parse(sessionStorage.getItem("ipnSession") || "null");
    document.querySelectorAll("[data-role-nav]").forEach(function (item) {
      if (!session || session.role === "cliente") { item.innerHTML = ""; return; }
      const isAdmin = session.role === "admin";
      item.innerHTML = '<a class="nav-link" href="' + root + (isAdmin ? "panel-admin/" : "panel-trabajador/") + '">' + (isAdmin ? "Administrador" : "Trabajador") + "</a>";
    });
    document.querySelectorAll("[data-session-link]").forEach(function (link) {
      if (session) {
        link.textContent = session.email + " (Cerrar sesión)";
        link.href = "#";
        link.onclick = function () { sessionStorage.removeItem("ipnSession"); location.href = root; };
      }
    });
  }

  const patterns = {
    name: /^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{3,}$/,
    email: /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/,
    institutionalEmail: /^[a-zA-Z0-9._%+-]+@ipn\.mx$/,
    phone: /^\d{10}$/,
    code: /^IPN-\d+$/,
    category: /^(playeras|sudaderas|accesorios|papeleria)$/,
    description: /^.{10,}$/s,
    image: /\.(png|jpe?g|gif|svg)$/i,
    price: /^\d+(\.\d{1,2})?$/,
    quantity: /^\d+$/,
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
      const okay = pattern && pattern.test(input.value.trim());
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

  window.IPNStore = { getProducts: getProducts, saveProducts: saveProducts, getCart: getCart, saveCart: saveCart, money: money, escapeHtml: escapeHtml, validateForm: validateForm };
  window.addEventListener("DOMContentLoaded", function () { renderChrome(); bindForms(); });
})();

// Funciones comunes de IPN Store.
//
// Este archivo se carga en todas las páginas. Al final, las funciones se
// agrupan en el objeto IPNStore para usarlas desde cada página, por ejemplo:
// IPNStore.getProducts(), IPNStore.getCart() o IPNStore.validateForm(form).

// La portada está en la raíz ("./") y las demás páginas en subcarpetas ("../").
// data-root, en la etiqueta body, indica desde dónde buscar la carpeta api/.
const apiRoot = (document.body.dataset.root || "../") + "api/";

// ---------- Comunicación con PHP ----------

// Envía una petición a un archivo PHP y devuelve la respuesta ya convertida
// desde JSON. Si PHP responde con error, se lanza ese mensaje para mostrarlo.
async function api(path, options) {
	let url = path;
	if (path.indexOf("api/") === 0) {
		url = apiRoot + path.substring(4);
	}
	if (!options) {
		options = {};
	}

	// credentials permite enviar la cookie de la sesión iniciada en PHP.
	const init = {
		credentials: "same-origin",
		headers: { Accept: "application/json" },
	};
	if (options.method) {
		init.method = options.method;
	}
	if (options.body !== undefined) {
		init.body = options.body;
	}
	if (options.headers) {
		for (const name in options.headers) {
			init.headers[name] = options.headers[name];
		}
	}

	// Los objetos normales se envían como JSON. FormData se deja igual porque
	// se usa para subir imágenes.
	if (init.body && typeof init.body === "object" && !(init.body instanceof FormData)) {
		init.headers["Content-Type"] = "application/json";
		init.body = JSON.stringify(init.body);
	}

	const response = await fetch(url, init);
	let data;
	try {
		data = await response.json();
	} catch (e) {
		data = {
			ok: false,
			error: "No se pudo conectar con el servidor. Revisa que Apache y MySQL estén corriendo en XAMPP.",
		};
	}
	if (!response.ok || data.ok === false) {
		throw new Error(data.error || "Error del servidor.");
	}
	return data;
}

// ---------- Sesión ----------

// Guarda la sesión consultada para no pedirla varias veces en la misma página.
// null significa "todavía no se consulta" y false significa "no hay sesión".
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
	if (sessionCache) {
		return sessionCache;
	}
	return null;
}

async function logout() {
	try {
		await api("api/auth/logout.php", { method: "POST", body: {} });
	} catch (e) {
		// Aunque falle la petición, se limpia la vista y se vuelve al inicio.
	}
	sessionCache = null;
	location.href = document.body.dataset.root || "../";
}

// ---------- Productos ----------

// Pide los productos a PHP. Solo se agregan a la URL los filtros que el
// usuario realmente seleccionó en el catálogo.
async function getProducts(filters) {
	const params = new URLSearchParams();
	if (filters && filters.q) {
		params.set("q", filters.q);
	}
	if (filters && filters.categoria) {
		params.set("categoria", filters.categoria);
	}
	if (filters && filters.color) {
		params.set("color", filters.color);
	}
	if (filters && filters.precio_max) {
		params.set("precio_max", filters.precio_max);
	}
	if (filters && filters.ofertas) {
		params.set("ofertas", "1");
	}

	let url = "api/productos.php";
	if (params.toString()) {
		url = url + "?" + params.toString();
	}
	const data = await api(url);
	return data.productos;
}

// ---------- Carrito ----------

async function getCart() {
	const data = await api("api/carrito.php");
	return data;
}

// Actualiza todos los contadores del carrito que aparezcan en la página.
function setCartBadge(cantidad) {
	const badges = document.querySelectorAll("[data-cart-count]");
	for (let i = 0; i < badges.length; i++) {
		badges[i].textContent = Number(cantidad) || 0;
	}
}

async function addToCart(codigo, cantidad) {
	const data = await api("api/carrito.php", {
		method: "POST",
		body: { codigo: codigo, cantidad: cantidad || 1 },
	});
	setCartBadge(data.cantidad);
	return data;
}

async function setCartQty(codigo, cantidad) {
	const data = await api("api/carrito.php", {
		method: "PATCH",
		body: { codigo: codigo, cantidad: cantidad },
	});
	setCartBadge(data.cantidad);
	return data;
}

async function removeFromCart(codigo) {
	const data = await api("api/carrito.php?codigo=" + encodeURIComponent(codigo), {
		method: "DELETE",
	});
	setCartBadge(data.cantidad);
	return data;
}

async function clearCart() {
	const data = await api("api/carrito.php?accion=vaciar", { method: "DELETE" });
	setCartBadge(0);
	return data;
}

async function updateCartBadge() {
	try {
		const cart = await getCart();
		setCartBadge(cart.cantidad);
	} catch (e) {
		setCartBadge(0);
	}
}

// ---------- Texto seguro y precios ----------

function money(value) {
	return "$" + Number(value).toFixed(2) + " MXN";
}

// Cambia caracteres especiales por entidades HTML. Así, un nombre guardado en
// la base de datos se muestra como texto y no se interpreta como código HTML.
function escapeHtml(value) {
	let text = String(value);
	text = text.replace(/&/g, "&amp;");
	text = text.replace(/</g, "&lt;");
	text = text.replace(/>/g, "&gt;");
	text = text.replace(/"/g, "&quot;");
	text = text.replace(/'/g, "&#039;");
	return text;
}

// ---------- Barra de navegación y pie de página ----------

// Construye el encabezado y el pie comunes. Después revisa la sesión para
// mostrar Ver perfil, el panel del rol y Cerrar sesión cuando corresponde.
async function renderChrome() {
	const root = document.body.dataset.root || "../";
	const nav = document.querySelector("[data-site-nav]");

	if (nav) {
		let html = "";
		html += '<div class="encabezado-proyecto sticky-top">';
		html += '<nav class="navbar navbar-expand-lg navbar-dark">';
		html += '<div class="container">';
		html += '<div class="navbar-brand d-flex align-items-center gap-3">';
		html += '<a href="https://www.ipn.mx/">';
		html +=
			'<img src="' +
			root +
			'imgs/LogoIPNBlanco.png" alt="Instituto Politécnico Nacional" class="logo-ipn">';
		html += "</a>";
		html += '<a class="marca-ipn link-navbar" href="https://www.ipn.mx/">';
		html += '<span class="marca-ipn-linea1">Instituto</span>';
		html += '<span class="marca-ipn-linea2">Politécnico Nacional</span>';
		html += "</a>";
		html += '<span class="divisor-marca"></span>';
		html += '<span class="nombre-tienda">';
		html += '<a href="' + root + '" class="link-navbar">';
		html += '<span class="nombre-tienda-linea1">IPN Store</span>';
		html += "</a>";
		html += '<a href="https://www.escom.ipn.mx/" class="link-navbar">';
		html += '<span class="nombre-tienda-linea2">ESCOM · IPN</span>';
		html += "</a>";
		html += "</span>";
		html += "</div>";
		html +=
			'<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal">';
		html += '<span class="navbar-toggler-icon"></span>';
		html += "</button>";
		html += '<div class="collapse navbar-collapse" id="menuPrincipal">';
		html += '<ul class="navbar-nav ms-auto">';
		html += '<li class="nav-item"><a class="nav-link" href="' + root + '">Inicio</a></li>';
		html +=
			'<li class="nav-item"><a class="nav-link" href="' +
			root +
			'catalogo/">Catálogo</a></li>';
		html += '<li class="nav-item">';
		html += '<a class="nav-link" href="' + root + 'carrito/" aria-label="Carrito de compras">';
		html += '<span aria-hidden="true">🛒</span>';
		html += '<span class="visually-hidden">Carrito de compras</span> ';
		html += '<span class="badge bg-light text-dark" data-cart-count>0</span>';
		html += "</a></li>";
		html += '<li class="nav-item" data-profile-nav></li>';
		html += '<li class="nav-item" data-role-nav></li>';
		html += '<li class="nav-item">';
		html +=
			'<a class="nav-link" href="' + root + 'login/" data-session-link>Iniciar sesión</a>';
		html += "</li>";
		html += "</ul></div></div></nav></div>";
		nav.innerHTML = html;
	}

	const footers = document.querySelectorAll("[data-site-footer]");
	for (let i = 0; i < footers.length; i++) {
		let footerHtml = "";
		footerHtml +=
			'<div class="container d-flex align-items-center justify-content-center gap-3">';
		footerHtml +=
			'<img src="' + root + 'imgs/LogoIPN.png" alt="Logotipo del IPN" class="logo-footer">';
		footerHtml +=
			'<img src="' +
			root +
			'imgs/escudo_ESCOM.svg" alt="Logotipo de ESCOM" class="logo-footer">';
		footerHtml += '<div class="vr custom-vr"></div>';
		footerHtml += '<div class="text-start">';
		footerHtml +=
			'<p class="mb-0 fw-bold">U. A. Tecnologías para el Desarrollo de Aplicaciones Web</p>';
		footerHtml +=
			'<p class="mb-0 text-muted small">Proyecto: Sistema de Control de Inventario</p>';
		footerHtml += "</div></div>";
		footers[i].innerHTML = footerHtml;
	}

	const session = await getSession();
	updateCartBadge();

	// Enlace al panel: solo aparece para trabajador y administrador.
	const roleItems = document.querySelectorAll("[data-role-nav]");
	for (let i = 0; i < roleItems.length; i++) {
		if (!session || session.rol_js === "cliente") {
			roleItems[i].innerHTML = "";
		} else if (session.rol_js === "admin") {
			roleItems[i].innerHTML =
				'<a class="nav-link" href="' + root + 'panel-admin/">Administrador</a>';
		} else {
			roleItems[i].innerHTML =
				'<a class="nav-link" href="' + root + 'panel-trabajador/">Trabajador</a>';
		}
	}

	// Enlace Ver perfil: aparece para cualquier usuario con sesión.
	const profileItems = document.querySelectorAll("[data-profile-nav]");
	for (let i = 0; i < profileItems.length; i++) {
		if (!session) {
			profileItems[i].innerHTML = "";
		} else {
			let nombre = session.nombre;
			if (!nombre) {
				nombre = session.correo;
			}
			profileItems[i].innerHTML =
				'<a class="nav-link" href="' +
				root +
				'perfil/" title="Ver perfil de ' +
				escapeHtml(nombre) +
				'">Ver perfil</a>';
		}
	}

	// Si hay sesión, Iniciar sesión se convierte en Cerrar sesión.
	const sessionLinks = document.querySelectorAll("[data-session-link]");
	for (let i = 0; i < sessionLinks.length; i++) {
		if (session) {
			sessionLinks[i].textContent = "Cerrar sesión";
			sessionLinks[i].href = "#";
			sessionLinks[i].onclick = function (event) {
				event.preventDefault();
				logout();
			};
		}
	}
}

// ---------- Validación de formularios con expresiones regulares ----------

// Cada campo indica su regla con data-pattern. Por ejemplo, un teléfono usa
// data-pattern="phone" y aquí se comprueba que tenga exactamente 10 dígitos.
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
	postalCode: /^\d{5}$/,
};

// Revisa todos los campos visibles del formulario. Devuelve true solo si
// todos cumplen su expresión regular.
function validateForm(form) {
	let valid = true;
	const inputs = form.querySelectorAll("[data-pattern]");

	for (let i = 0; i < inputs.length; i++) {
		const input = inputs[i];

		// Los campos ocultos no se validan; por ejemplo, el descuento cuando
		// el producto no está en oferta.
		if (input.closest(".d-none")) {
			continue;
		}

		const pattern = patterns[input.dataset.pattern];
		let field = input.closest(".mb-3, .mb-4, .col-md-6");
		if (!field) {
			field = input.parentElement;
		}
		const message = field.querySelector(".error-message, .invalid-feedback");
		let value = input.value.trim();

		// La tarjeta se escribe con espacios: 0000 0000 0000 0000.
		// Se quitan antes de comprobar los 16 dígitos.
		if (input.dataset.pattern === "card") {
			value = value.replace(/\s+/g, "");
		}

		let okay = false;
		if (
			input.type === "file" &&
			input.dataset.pattern === "optionalImage" &&
			!input.files.length
		) {
			// Al editar un producto, dejar la imagen vacía conserva la actual.
			okay = true;
		} else if (pattern && pattern.test(value)) {
			okay = true;
		}

		input.classList.toggle("is-invalid", !okay);
		input.classList.toggle("is-valid", okay);

		if (message) {
			if (okay) {
				message.textContent = "";
			} else if (input.dataset.error) {
				message.textContent = input.dataset.error;
			} else {
				message.textContent = "Dato inválido.";
			}
		}
		if (!okay) {
			valid = false;
		}
	}
	return valid;
}

// Conecta los formularios que tienen data-validate. Primero se validan y,
// si todo está bien, se llama la función indicada en data-action.
function bindForms() {
	const forms = document.querySelectorAll("form[data-validate]");
	for (let i = 0; i < forms.length; i++) {
		forms[i].addEventListener("submit", function (event) {
			event.preventDefault();
			if (!validateForm(forms[i])) {
				alert("Por favor, verifica los datos en rojo antes de continuar.");
				return;
			}
			if (forms[i].dataset.action) {
				window[forms[i].dataset.action](forms[i]);
			}
		});
	}
}

// ---------- Funciones disponibles para las páginas ----------

window.IPNStore = {
	api: api,
	getSession: getSession,
	logout: logout,
	getProducts: getProducts,
	getCart: getCart,
	addToCart: addToCart,
	setCartQty: setCartQty,
	removeFromCart: removeFromCart,
	clearCart: clearCart,
	money: money,
	escapeHtml: escapeHtml,
	validateForm: validateForm,
	updateCartBadge: updateCartBadge,
	setCartBadge: setCartBadge,
};

// Cuando el HTML ya cargó, se construyen el encabezado/pie y se conectan
// los formularios.
window.addEventListener("DOMContentLoaded", function () {
	renderChrome();
	bindForms();
});

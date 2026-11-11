function validarAdmin() {
    let nombre = document.getElementById("nombre").value;
    let correo = document.getElementById("correo").value;
    let password = document.getElementById("password").value;

    const patronNombre = /^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/;
    const patronCorreo = /^[a-zA-Z0-9._%+-]+@ipn\.mx$/;                  
    const patronPassword = /^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d]{8,}$/;    

    let formularioValido = true;

    if (patronNombre.test(nombre) == false) {
        document.getElementById("errorNombre").style.display = "block";
        formularioValido = false;
    } else {
        document.getElementById("errorNombre").style.display = "none";
    }

    if (patronCorreo.test(correo) == false) {
        document.getElementById("errorCorreo").style.display = "block";
        formularioValido = false;
    } else {
        document.getElementById("errorCorreo").style.display = "none";
    }

    if (patronPassword.test(password) == false) {
        document.getElementById("errorPassword").style.display = "block";
        formularioValido = false;
    } else {
        document.getElementById("errorPassword").style.display = "none";
    }

    if (formularioValido == false) {
        alert("Por favor, verifica los datos en rojo antes de continuar.");
        return false;
    }

    alert("Datos verificados correctamente. Ahora puedes presionar 'Enviar'.");
    return true;
}

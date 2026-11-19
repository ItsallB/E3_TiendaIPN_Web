function validarAdmin() {
    let correo = document.getElementById("correo").value;

    const patronCorreo = /^[a-zA-Z0-9._%+-]+@ipn\.mx$/;

    let formularioValido = true;

    if (patronCorreo.test(correo) == false) {
        document.getElementById("errorCorreo").style.display = "block";
        formularioValido = false;
    } else {
        document.getElementById("errorCorreo").style.display = "none";
    }

    if (formularioValido == false) {
        alert("Por favor, verifica los datos en rojo antes de continuar.");
        return false;
    }

    alert("Datos verificados correctamente. Ahora puedes presionar 'Enviar'.");
    return true;
}

<?php
require_once "conexion.php";
$mensaje = "";

if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $mensaje = "Simulación completada: se registró asistencia y movimiento para " . ($_GET["emp"] ?? "un empleado") . ".";
} elseif (isset($_GET["sim"]) && $_GET["sim"] === "error") {
    $mensaje = "Error en simulación: " . ($_GET["msg"] ?? "no se pudo completar");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $idEmp = (int)$_POST["id_empleado"];
    $fecha = $_POST["fecha"];
    $entrada = $_POST["hora_entrada"] ?: null;
    $salida = $_POST["hora_salida"] ?: null;
    $retardo = (int)($_POST["minutos_retardo"] ?? 0);
    $extra = (float)($_POST["horas_extra"] ?? 0);
    $estatus = $_POST["estatus"];
    $obs = trim($_POST["observaciones"]) ?: null;

    $stmt = $conexion->prepare("
        INSERT INTO asistencias (id_empleado, fecha, hora_entrada, hora_salida, minutos_retardo, horas_extra, estatus, observaciones)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            hora_entrada = VALUES(hora_entrada),
            hora_salida = VALUES(hora_salida),
            minutos_retardo = VALUES(minutos_retardo),
            horas_extra = VALUES(horas_extra),
            estatus = VALUES(estatus),
            observaciones = VALUES(observaciones)
    ");
    $stmt->bind_param("isssidss", $idEmp, $fecha, $entrada, $salida, $retardo, $extra, $estatus, $obs);

    if ($stmt->execute()) {
        $mensaje = "Asistencia guardada correctamente.";
    } else {
        $mensaje = "Error: " . $stmt->error;
    }
}

$listaEmp = $conexion->query("SELECT id_empleado, codigo_empleado, nombre, apellido_paterno FROM empleados WHERE estatus = 'activo' ORDER BY id_empleado ASC");
$asistencias = $conexion->query("
    SELECT a.*, e.codigo_empleado, CONCAT(e.nombre, ' ', e.apellido_paterno) AS emp
    FROM asistencias a
    JOIN empleados e ON a.id_empleado = e.id_empleado
    ORDER BY a.fecha DESC, a.id_asistencia DESC
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Asistencias - Capital Humano</title>
  <link rel="stylesheet" href="estilos.css">
</head>
<body>
<div class="layout">
  <aside class="sidebar">
    <div class="marca">
      <div class="marca-titulo">Capital Humano</div>
      <div class="marca-sub">Nómina · Asistencia · Vacaciones</div>
    </div>
    <nav class="nav-lista">
      <a href="index.php">Resumen general</a>
      <a href="empleados.php">Empleados</a>
      <a href="asistencias.php" class="activo">Asistencias</a>
      <a href="vacaciones.php">Vacaciones</a>
      <a href="nomina.php">Nómina</a>
      <a href="reportes.php">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Control de asistencia</h1>
        <p>Entradas, salidas, retardos, faltas y horas extra</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=asistencias.php" class="btn btn-simular">Simular movimientos</a>
      </div>
    </header>

    <?php if ($mensaje): ?>
      <div class="alerta"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Registrar asistencia</h2>
      </div>
      <form method="POST" class="form-grid">
        <select name="id_empleado" required>
          <option value="">Empleado...</option>
          <?php while ($emp = $listaEmp->fetch_assoc()): ?>
            <option value="<?= $emp['id_empleado'] ?>"><?= htmlspecialchars($emp['codigo_empleado'] . ' - ' . $emp['nombre'] . ' ' . $emp['apellido_paterno']) ?></option>
          <?php endwhile; ?>
        </select>
        <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" required>
        <input type="time" name="hora_entrada" value="09:00">
        <input type="time" name="hora_salida" value="18:00">
        <input type="number" name="minutos_retardo" min="0" value="0" placeholder="Min. retardo">
        <input type="number" step="0.5" name="horas_extra" min="0" value="0" placeholder="Horas extra">
        <select name="estatus">
          <option value="puntual">Puntual</option>
          <option value="retardo">Retardo</option>
          <option value="falta">Falta</option>
          <option value="permiso">Permiso</option>
          <option value="vacaciones">Vacaciones</option>
          <option value="incapacidad">Incapacidad</option>
        </select>
        <input type="text" name="observaciones" placeholder="Observaciones">
        <button type="submit" class="btn btn-primario">Guardar</button>
      </form>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Registro de asistencias</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Fecha</th><th>Código</th><th>Empleado</th><th>Entrada</th><th>Salida</th><th>Retardo</th><th>H. Extra</th><th>Estatus</th><th>Observaciones</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($a = $asistencias->fetch_assoc()): ?>
            <tr>
              <td><?= $a['fecha'] ?></td>
              <td><?= htmlspecialchars($a['codigo_empleado']) ?></td>
              <td><?= htmlspecialchars($a['emp']) ?></td>
              <td><?= $a['hora_entrada'] ?: '-' ?></td>
              <td><?= $a['hora_salida'] ?: '-' ?></td>
              <td><?= (int)$a['minutos_retardo'] ?> min</td>
              <td><?= $a['horas_extra'] ?></td>
              <td><span class="pill"><?= htmlspecialchars($a['estatus']) ?></span></td>
              <td><?= htmlspecialchars($a['observaciones'] ?? '-') ?></td>
            </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</div>
</body>
</html>
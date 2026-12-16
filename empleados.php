<?php
require_once "conexion.php";
$mensaje = "";

if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $mensaje = "Simulación completada: se agregó " . ($_GET["emp"] ?? "un empleado") . " con asistencia y nómina.";
} elseif (isset($_GET["sim"]) && $_GET["sim"] === "error") {
    $mensaje = "Error en simulación: " . ($_GET["msg"] ?? "no se pudo completar");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $codigo = trim($_POST["codigo_empleado"]);
    $nombre = trim($_POST["nombre"]);
    $paterno = trim($_POST["apellido_paterno"]);
    $materno = trim($_POST["apellido_materno"]) ?: null;
    $email = trim($_POST["email"]);
    $ingreso = $_POST["fecha_ingreso"];
    $idDepto = (int)$_POST["id_departamento"];
    $idPuesto = (int)$_POST["id_puesto"];
    $salario = (float)$_POST["salario_diario"];

    $stmt = $conexion->prepare("
        INSERT INTO empleados (
            codigo_empleado, nombre, apellido_paterno, apellido_materno,
            email, fecha_ingreso, id_departamento, id_puesto, salario_diario
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("ssssssiid", $codigo, $nombre, $paterno, $materno, $email, $ingreso, $idDepto, $idPuesto, $salario);

    if ($stmt->execute()) {
        $nuevoId = $conexion->insert_id;
        $saldo = $conexion->prepare("
            INSERT INTO saldos_vacaciones (id_empleado, anio_periodo, dias_asignados, dias_tomados, dias_pendientes_aprobacion)
            VALUES (?, YEAR(CURDATE()), 12.00, 0.00, 0.00)
        ");
        $saldo->bind_param("i", $nuevoId);
        $saldo->execute();
        $mensaje = "Empleado registrado correctamente.";
    } else {
        $mensaje = "Error al guardar: " . $stmt->error;
    }
}

$deptos = $conexion->query("SELECT id_departamento, nombre FROM departamentos WHERE activo = TRUE");
$puestos = $conexion->query("SELECT id_puesto, nombre, salario_base_mensual FROM puestos WHERE activo = TRUE");
$empleados = $conexion->query("
    SELECT e.*, d.nombre AS depto, p.nombre AS puesto
    FROM empleados e
    JOIN departamentos d ON e.id_departamento = d.id_departamento
    JOIN puestos p ON e.id_puesto = p.id_puesto
    ORDER BY e.id_empleado ASC
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Empleados - Capital Humano</title>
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
      <a href="empleados.php" class="activo">Empleados</a>
      <a href="asistencias.php">Asistencias</a>
      <a href="vacaciones.php">Vacaciones</a>
      <a href="nomina.php">Nómina</a>
      <a href="reportes.php">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Gestión de empleados</h1>
        <p>Alta de personal, asignación de área y salario diario</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=empleados.php" class="btn btn-simular">Simular movimientos</a>
      </div>
    </header>

    <?php if ($mensaje): ?>
      <div class="alerta"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Registrar empleado</h2>
      </div>
      <form method="POST" class="form-grid">
        <input type="text" name="codigo_empleado" placeholder="Código (ej. EMP-007)" required>
        <input type="text" name="nombre" placeholder="Nombre" required>
        <input type="text" name="apellido_paterno" placeholder="Apellido paterno" required>
        <input type="text" name="apellido_materno" placeholder="Apellido materno">
        <input type="email" name="email" placeholder="Correo electrónico" required>
        <input type="date" name="fecha_ingreso" value="<?= date('Y-m-d') ?>" required>
        <select name="id_departamento" required>
          <option value="">Departamento...</option>
          <?php while ($d = $deptos->fetch_assoc()): ?>
            <option value="<?= $d['id_departamento'] ?>"><?= htmlspecialchars($d['nombre']) ?></option>
          <?php endwhile; ?>
        </select>
        <select name="id_puesto" required>
          <option value="">Puesto...</option>
          <?php while ($p = $puestos->fetch_assoc()): ?>
            <option value="<?= $p['id_puesto'] ?>"><?= htmlspecialchars($p['nombre']) ?></option>
          <?php endwhile; ?>
        </select>
        <input type="number" step="0.01" name="salario_diario" placeholder="Salario diario" required>
        <button type="submit" class="btn btn-primario">Guardar empleado</button>
      </form>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Lista de empleados</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Código</th><th>Nombre</th><th>Departamento</th><th>Puesto</th><th>Ingreso</th><th>Salario diario</th><th>Estatus</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($e = $empleados->fetch_assoc()): ?>
            <tr>
              <td><strong><?= htmlspecialchars($e['codigo_empleado']) ?></strong></td>
              <td><?= htmlspecialchars($e['nombre'] . ' ' . $e['apellido_paterno'] . ' ' . ($e['apellido_materno'] ?? '')) ?></td>
              <td><?= htmlspecialchars($e['depto']) ?></td>
              <td><?= htmlspecialchars($e['puesto']) ?></td>
              <td><?= $e['fecha_ingreso'] ?></td>
              <td>$<?= number_format((float)$e['salario_diario'], 2) ?></td>
              <td><span class="pill"><?= htmlspecialchars($e['estatus']) ?></span></td>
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
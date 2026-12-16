<?php
require_once "conexion.php";

$aviso = "";
if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $empSim = $_GET["emp"] ?? "empleado";
    $aviso = "Simulación completada: se creó a $empSim con su asistencia y cálculo de nómina.";
} elseif (isset($_GET["sim"]) && $_GET["sim"] === "error") {
    $aviso = "Error en simulación: " . ($_GET["msg"] ?? "no se pudo completar");
}

$totalEmp = $conexion->query("SELECT COUNT(*) AS c FROM empleados WHERE estatus = 'activo'")->fetch_assoc()["c"];
$totalAsis = $conexion->query("SELECT COUNT(*) AS c FROM asistencias")->fetch_assoc()["c"];
$totalVac = $conexion->query("SELECT COUNT(*) AS c FROM solicitudes_vacaciones WHERE estatus = 'pendiente'")->fetch_assoc()["c"];
$totalNom = $conexion->query("SELECT IFNULL(SUM(total_neto), 0) AS s FROM nominas WHERE estatus IN ('aprobada','pagada')")->fetch_assoc()["s"];
$ultimasNom = $conexion->query("
    SELECT n.*, p.clave_periodo, e.codigo_empleado, CONCAT(e.nombre, ' ', e.apellido_paterno) AS emp, d.nombre AS depto
    FROM nominas n
    JOIN periodos_nomina p ON n.id_periodo = p.id_periodo
    JOIN empleados e ON n.id_empleado = e.id_empleado
    JOIN departamentos d ON e.id_departamento = d.id_departamento
    ORDER BY n.id_nomina DESC
    LIMIT 8
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Panel RRHH - Inicio</title>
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
      <a href="index.php" class="activo">Resumen general</a>
      <a href="empleados.php">Empleados</a>
      <a href="asistencias.php">Asistencias</a>
      <a href="vacaciones.php">Vacaciones</a>
      <a href="nomina.php">Nómina</a>
      <a href="reportes.php">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Resumen general</h1>
        <p>Estado actual de la plantilla, registros de asistencia y nómina</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=index.php" class="btn btn-simular">Simular movimientos</a>
        <a href="reportes.php?tipo=nomina" class="btn btn-secundario">Ver reporte PDF</a>
      </div>
    </header>

    <?php if ($aviso): ?>
      <div class="alerta"><?= htmlspecialchars($aviso) ?></div>
    <?php endif; ?>

    <section class="kpis">
      <div class="kpi-card">
        <span>Empleados activos</span>
        <strong><?= (int)$totalEmp ?></strong>
      </div>
      <div class="kpi-card">
        <span>Registros de asistencia</span>
        <strong><?= (int)$totalAsis ?></strong>
      </div>
      <div class="kpi-card">
        <span>Vacaciones pendientes</span>
        <strong><?= (int)$totalVac ?></strong>
      </div>
      <div class="kpi-card">
        <span>Nómina aprobada / pagada</span>
        <strong>$<?= number_format((float)$totalNom, 2) ?></strong>
      </div>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Últimos movimientos de nómina</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Periodo</th>
              <th>Código</th>
              <th>Empleado</th>
              <th>Departamento</th>
              <th>Neto</th>
              <th>Estatus</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($r = $ultimasNom->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($r["clave_periodo"]) ?></td>
              <td><?= htmlspecialchars($r["codigo_empleado"]) ?></td>
              <td><?= htmlspecialchars($r["emp"]) ?></td>
              <td><?= htmlspecialchars($r["depto"]) ?></td>
              <td><strong>$<?= number_format((float)$r["total_neto"], 2) ?></strong></td>
              <td><span class="pill"><?= htmlspecialchars($r["estatus"]) ?></span></td>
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
<?php
require_once "conexion.php";
$tipo = $_GET['tipo'] ?? 'nomina';
$aviso = "";

if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $aviso = "Simulación completada: se agregaron movimientos para " . ($_GET["emp"] ?? "un empleado") . ".";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Reportes PDF - Capital Humano</title>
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
      <a href="asistencias.php">Asistencias</a>
      <a href="vacaciones.php">Vacaciones</a>
      <a href="nomina.php">Nómina</a>
      <a href="reportes.php" class="activo">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Reportes y exportación PDF</h1>
        <p>Consulta y guarda como PDF la información de nómina, asistencia o vacaciones</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=reportes.php" class="btn btn-simular">Simular movimientos</a>
        <button type="button" onclick="window.print()" class="btn btn-primario">Guardar / Imprimir PDF</button>
      </div>
    </header>

    <?php if ($aviso): ?>
      <div class="alerta"><?= htmlspecialchars($aviso) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Seleccionar reporte</h2>
        <div class="fila-acciones no-imprimir">
          <a href="reportes.php?tipo=nomina" class="btn <?= $tipo === 'nomina' ? 'btn-primario' : 'btn-secundario' ?>">Nómina</a>
          <a href="reportes.php?tipo=asistencias" class="btn <?= $tipo === 'asistencias' ? 'btn-primario' : 'btn-secundario' ?>">Asistencias</a>
          <a href="reportes.php?tipo=vacaciones" class="btn <?= $tipo === 'vacaciones' ? 'btn-primario' : 'btn-secundario' ?>">Vacaciones</a>
        </div>
      </div>

      <div class="tabla-responsive">
        <?php if ($tipo === 'asistencias'): ?>
          <table>
            <thead>
              <tr><th>Fecha</th><th>Empleado</th><th>Entrada</th><th>Salida</th><th>Retardo</th><th>H. Extra</th><th>Estatus</th></tr>
            </thead>
            <tbody>
              <?php
              $res = $conexion->query("SELECT a.*, CONCAT(e.nombre,' ',e.apellido_paterno) AS emp FROM asistencias a JOIN empleados e ON a.id_empleado=e.id_empleado ORDER BY a.fecha DESC");
              while ($r = $res->fetch_assoc()):
              ?>
              <tr>
                <td><?= $r['fecha'] ?></td>
                <td><?= htmlspecialchars($r['emp']) ?></td>
                <td><?= $r['hora_entrada'] ?: '-' ?></td>
                <td><?= $r['hora_salida'] ?: '-' ?></td>
                <td><?= (int)$r['minutos_retardo'] ?> min</td>
                <td><?= $r['horas_extra'] ?></td>
                <td><span class="pill"><?= htmlspecialchars($r['estatus']) ?></span></td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        <?php elseif ($tipo === 'vacaciones'): ?>
          <table>
            <thead>
              <tr><th>Empleado</th><th>Año</th><th>Asignados</th><th>Tomados</th><th>Pendientes</th><th>Disponibles</th></tr>
            </thead>
            <tbody>
              <?php
              $res = $conexion->query("SELECT s.*, CONCAT(e.nombre,' ',e.apellido_paterno) AS emp, (s.dias_asignados - s.dias_tomados - s.dias_pendientes_aprobacion) AS disp FROM saldos_vacaciones s JOIN empleados e ON s.id_empleado=e.id_empleado");
              while ($r = $res->fetch_assoc()):
              ?>
              <tr>
                <td><?= htmlspecialchars($r['emp']) ?></td>
                <td><?= $r['anio_periodo'] ?></td>
                <td><?= $r['dias_asignados'] ?></td>
                <td><?= $r['dias_tomados'] ?></td>
                <td><?= $r['dias_pendientes_aprobacion'] ?></td>
                <td><strong><?= $r['disp'] ?></strong></td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        <?php else: ?>
          <table>
            <thead>
              <tr><th>Periodo</th><th>Empleado</th><th>Días</th><th>Percepciones</th><th>Deducciones</th><th>Neto</th><th>Estatus</th></tr>
            </thead>
            <tbody>
              <?php
              $res = $conexion->query("SELECT n.*, p.clave_periodo, CONCAT(e.nombre,' ',e.apellido_paterno) AS emp FROM nominas n JOIN periodos_nomina p ON n.id_periodo=p.id_periodo JOIN empleados e ON n.id_empleado=e.id_empleado ORDER BY n.id_nomina DESC");
              while ($r = $res->fetch_assoc()):
              ?>
              <tr>
                <td><?= htmlspecialchars($r['clave_periodo']) ?></td>
                <td><?= htmlspecialchars($r['emp']) ?></td>
                <td><?= $r['dias_trabajados'] ?></td>
                <td>$<?= number_format((float)$r['total_percepciones'], 2) ?></td>
                <td>$<?= number_format((float)$r['total_deducciones'], 2) ?></td>
                <td><strong>$<?= number_format((float)$r['total_neto'], 2) ?></strong></td>
                <td><span class="pill"><?= htmlspecialchars($r['estatus']) ?></span></td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>
  </main>
</div>
</body>
</html>
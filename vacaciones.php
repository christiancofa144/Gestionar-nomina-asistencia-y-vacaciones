<?php
require_once "conexion.php";
$mensaje = "";

if (isset($_GET["sim"]) && $_GET["sim"] === "ok") {
    $mensaje = "Simulación completada: se agregó " . ($_GET["emp"] ?? "un empleado") . " con su saldo de vacaciones y movimientos.";
} elseif (isset($_GET["sim"]) && $_GET["sim"] === "error") {
    $mensaje = "Error en simulación: " . ($_GET["msg"] ?? "no se pudo completar");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["crear_solicitud"])) {
        $idEmp = (int)$_POST["id_empleado"];
        $inicio = $_POST["fecha_inicio"];
        $fin = $_POST["fecha_fin"];
        $dias = (float)$_POST["dias_solicitados"];
        $motivo = trim($_POST["motivo"]) ?: null;

        $conexion->begin_transaction();
        try {
            $upd = $conexion->prepare("
                UPDATE saldos_vacaciones
                SET dias_pendientes_aprobacion = dias_pendientes_aprobacion + ?
                WHERE id_empleado = ? AND anio_periodo = YEAR(?)
            ");
            $upd->bind_param("dis", $dias, $idEmp, $inicio);
            if (!$upd->execute() || $conexion->affected_rows === 0) {
                throw new Exception("No hay saldo registrado o los días superan el límite disponible.");
            }

            $ins = $conexion->prepare("
                INSERT INTO solicitudes_vacaciones (id_empleado, fecha_inicio, fecha_fin, dias_solicitados, motivo)
                VALUES (?, ?, ?, ?, ?)
            ");
            $ins->bind_param("issds", $idEmp, $inicio, $fin, $dias, $motivo);
            $ins->execute();

            $conexion->commit();
            $mensaje = "Solicitud de vacaciones registrada.";
        } catch (Throwable $e) {
            $conexion->rollback();
            $mensaje = "Error: " . $e->getMessage();
        }
    } elseif (isset($_POST["resolver_solicitud"])) {
        $idSol = (int)$_POST["id_solicitud"];
        $accion = $_POST["accion"];

        $conexion->begin_transaction();
        try {
            $sol = $conexion->query("SELECT * FROM solicitudes_vacaciones WHERE id_solicitud = $idSol FOR UPDATE")->fetch_assoc();
            if ($sol && $sol["estatus"] === "pendiente") {
                $dias = (float)$sol["dias_solicitados"];
                $idEmp = (int)$sol["id_empleado"];
                $anio = date("Y", strtotime($sol["fecha_inicio"]));

                if ($accion === "aprobada") {
                    $conexion->query("
                        UPDATE saldos_vacaciones
                        SET dias_pendientes_aprobacion = dias_pendientes_aprobacion - $dias,
                            dias_tomados = dias_tomados + $dias
                        WHERE id_empleado = $idEmp AND anio_periodo = $anio
                    ");
                } else {
                    $conexion->query("
                        UPDATE saldos_vacaciones
                        SET dias_pendientes_aprobacion = dias_pendientes_aprobacion - $dias
                        WHERE id_empleado = $idEmp AND anio_periodo = $anio
                    ");
                }

                $stmt = $conexion->prepare("UPDATE solicitudes_vacaciones SET estatus = ?, fecha_resolucion = NOW() WHERE id_solicitud = ?");
                $stmt->bind_param("si", $accion, $idSol);
                $stmt->execute();
            }
            $conexion->commit();
            $mensaje = "Solicitud actualizada a: $accion.";
        } catch (Throwable $e) {
            $conexion->rollback();
            $mensaje = "Error al resolver: " . $e->getMessage();
        }
    }
}

$empleados = $conexion->query("SELECT id_empleado, codigo_empleado, nombre, apellido_paterno FROM empleados WHERE estatus = 'activo' ORDER BY id_empleado ASC");
$solicitudes = $conexion->query("
    SELECT sv.*, e.codigo_empleado, CONCAT(e.nombre, ' ', e.apellido_paterno) AS emp
    FROM solicitudes_vacaciones sv
    JOIN empleados e ON sv.id_empleado = e.id_empleado
    ORDER BY sv.id_solicitud DESC
");
$saldos = $conexion->query("
    SELECT s.*, e.codigo_empleado, CONCAT(e.nombre, ' ', e.apellido_paterno) AS emp,
           (s.dias_asignados - s.dias_tomados - s.dias_pendientes_aprobacion) AS disponibles
    FROM saldos_vacaciones s
    JOIN empleados e ON s.id_empleado = e.id_empleado
    ORDER BY e.id_empleado ASC
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Vacaciones - Capital Humano</title>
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
      <a href="vacaciones.php" class="activo">Vacaciones</a>
      <a href="nomina.php">Nómina</a>
      <a href="reportes.php">Reportes PDF</a>
    </nav>
  </aside>

  <main class="contenido">
    <header class="encabezado">
      <div>
        <h1>Vacaciones y saldos</h1>
        <p>Solicitudes, autorización y días disponibles por periodo</p>
      </div>
      <div class="fila-acciones">
        <a href="simular.php?volver=vacaciones.php" class="btn btn-simular">Simular movimientos</a>
      </div>
    </header>

    <?php if ($mensaje): ?>
      <div class="alerta"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Solicitar vacaciones</h2>
      </div>
      <form method="POST" class="form-grid">
        <input type="hidden" name="crear_solicitud" value="1">
        <select name="id_empleado" required>
          <option value="">Empleado...</option>
          <?php while ($e = $empleados->fetch_assoc()): ?>
            <option value="<?= $e['id_empleado'] ?>"><?= htmlspecialchars($e['codigo_empleado'] . ' - ' . $e['nombre'] . ' ' . $e['apellido_paterno']) ?></option>
          <?php endwhile; ?>
        </select>
        <input type="date" name="fecha_inicio" required>
        <input type="date" name="fecha_fin" required>
        <input type="number" step="0.5" min="0.5" name="dias_solicitados" placeholder="Días" required>
        <input type="text" name="motivo" placeholder="Motivo">
        <button type="submit" class="btn btn-primario">Solicitar</button>
      </form>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Solicitudes de vacaciones</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Empleado</th><th>Inicio</th><th>Fin</th><th>Días</th><th>Motivo</th><th>Estatus</th><th>Acción</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($s = $solicitudes->fetch_assoc()): ?>
            <tr>
              <td><?= htmlspecialchars($s['codigo_empleado'] . ' - ' . $s['emp']) ?></td>
              <td><?= $s['fecha_inicio'] ?></td>
              <td><?= $s['fecha_fin'] ?></td>
              <td><?= $s['dias_solicitados'] ?></td>
              <td><?= htmlspecialchars($s['motivo'] ?? '-') ?></td>
              <td><span class="pill"><?= htmlspecialchars($s['estatus']) ?></span></td>
              <td>
                <?php if ($s['estatus'] === 'pendiente'): ?>
                  <form method="POST" class="fila-acciones">
                    <input type="hidden" name="resolver_solicitud" value="1">
                    <input type="hidden" name="id_solicitud" value="<?= $s['id_solicitud'] ?>">
                    <button type="submit" name="accion" value="aprobada" class="btn btn-primario">Aprobar</button>
                    <button type="submit" name="accion" value="rechazada" class="btn btn-secundario">Rechazar</button>
                  </form>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
            </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="tarjeta">
      <div class="tarjeta-titulo">
        <h2>Saldos de vacaciones</h2>
      </div>
      <div class="tabla-responsive">
        <table>
          <thead>
            <tr>
              <th>Código</th><th>Empleado</th><th>Año</th><th>Asignados</th><th>Tomados</th><th>Pendientes</th><th>Disponibles</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($sd = $saldos->fetch_assoc()): ?>
            <tr>
              <td><strong><?= htmlspecialchars($sd['codigo_empleado']) ?></strong></td>
              <td><?= htmlspecialchars($sd['emp']) ?></td>
              <td><?= $sd['anio_periodo'] ?></td>
              <td><?= $sd['dias_asignados'] ?></td>
              <td><?= $sd['dias_tomados'] ?></td>
              <td><?= $sd['dias_pendientes_aprobacion'] ?></td>
              <td><strong><?= $sd['disponibles'] ?></strong></td>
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
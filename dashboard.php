<?php
require_once "config.php";
verificarLogin();

$titulo = "Dashboard";

$mes = isset($_GET["mes"]) ? (int)$_GET["mes"] : (int)date("m");
$ano = isset($_GET["ano"]) ? (int)$_GET["ano"] : (int)date("Y");

$sql = "
SELECT 
    c.id,
    c.numero_socio,
    c.nome,
    c.socio_fundador,
    c.pilates_danca,
    p.nome AS plano,
    p.preco_normal,
    p.preco_fundador,
    COALESCE(pg.estado, 'Não pago') AS estado,
    COALESCE(pg.valor_pago, 0) AS valor_pago,
    CASE 
        WHEN c.socio_fundador = 1 THEN COALESCE(p.preco_fundador, 0)
        ELSE COALESCE(p.preco_normal, 0)
    END 
    + CASE 
        WHEN c.pilates_danca = 1 THEN 2
        ELSE 0
    END AS valor_mensal
FROM clientes c
LEFT JOIN planos p ON c.plano_id = p.id
LEFT JOIN pagamentos pg 
    ON pg.cliente_id = c.id 
    AND pg.mes = ? 
    AND pg.ano = ?
WHERE c.ativo = 1
ORDER BY c.numero_socio ASC
";

$stmt = $mysql->prepare($sql);
$stmt->bind_param("ii", $mes, $ano);
$stmt->execute();
$resultado = $stmt->get_result();

$totalPrevisto = 0;
$totalRecebido = 0;
$totalFalta = 0;
$clientesPagos = 0;
$clientesDivida = 0;
$clientes = [];

while ($row = $resultado->fetch_assoc()) {
    $valorMensal = (float)$row["valor_mensal"];
    $valorPago = (float)$row["valor_pago"];

    if ($row["estado"] === "Isento") {
        $valorMensal = 0;
    }

    $totalPrevisto += $valorMensal;
    $totalRecebido += $valorPago;

    if ($row["estado"] === "Pago" || $row["estado"] === "Isento") {
        $clientesPagos++;
    } else {
        $clientesDivida++;
    }

    $row["valor_mensal"] = $valorMensal;
    $clientes[] = $row;
}

$totalFalta = $totalPrevisto - $totalRecebido;

require_once "header.php";
?>

<h1>Dashboard</h1>
<?php require_once "seguros_alertas.php"; ?>

<form method="GET" class="filtros">
    <select name="mes">
        <?php for ($i = 1; $i <= 12; $i++): ?>
            <option value="<?php echo $i; ?>" <?php if ($i == $mes) echo "selected"; ?>>
                <?php echo nomeMes($i); ?>
            </option>
        <?php endfor; ?>
    </select>

    <input type="number" name="ano" value="<?php echo $ano; ?>">

    <button type="submit">Ver mês</button>
</form>

<h2><?php echo nomeMes($mes) . " de " . $ano; ?></h2>

<div class="cards">
    <div class="card">
        <span>Total previsto</span>
        <strong><?php echo number_format($totalPrevisto, 2, ',', '.'); ?>€</strong>
    </div>

    <div class="card verde">
        <span>Total recebido</span>
        <strong><?php echo number_format($totalRecebido, 2, ',', '.'); ?>€</strong>
    </div>

    <div class="card vermelho">
        <span>Total em falta</span>
        <strong><?php echo number_format($totalFalta, 2, ',', '.'); ?>€</strong>
    </div>

    <div class="card">
        <span>Clientes pagos/isentos</span>
        <strong><?php echo $clientesPagos; ?></strong>
    </div>

    <div class="card vermelho">
        <span>Clientes em dívida</span>
        <strong><?php echo $clientesDivida; ?></strong>
    </div>
</div>

<section class="box">
    <h2>Clientes em falta</h2>

    <table>
        <thead>
            <tr>
                <th>Nº Sócio</th>
                <th>Nome</th>
                <th>Plano</th>
                <th>Tipo</th>
                <th>Valor</th>
                <th>Estado</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($clientes as $cliente): ?>
                <?php if ($cliente["estado"] !== "Pago" && $cliente["estado"] !== "Isento"): ?>
                    <tr>
                        <td><?php echo e($cliente["numero_socio"]); ?></td>

                        <td><?php echo e($cliente["nome"]); ?></td>

                        <td>
                            <?php echo e($cliente["plano"]); ?>

                            <?php if ((int)$cliente["pilates_danca"] === 1): ?>
                                <br><small>+ Pilates/Dança</small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php echo ((int)$cliente["socio_fundador"] === 1) ? "Sócio Fundador" : "Normal"; ?>
                        </td>

                        <td><?php echo number_format($cliente["valor_mensal"], 2, ',', '.'); ?>€</td>

                        <td>
                            <span class="estado estado-nao">
                                <?php echo e($cliente["estado"]); ?>
                            </span>
                        </td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

</main>
</body>
</html>
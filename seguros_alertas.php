<?php
if (!isset($mes)) {
    $mes = (int)date("m");
}

if (!isset($ano)) {
    $ano = (int)date("Y");
}

/* VALOR DO SEGURO */
$valorSeguro = 20.00;

$resValorSeguro = $mysql->query("
    SELECT COALESCE(preco_normal, preco, 20.00) AS valor_seguro
    FROM planos
    WHERE codigo = 'S'
    LIMIT 1
");

if ($resValorSeguro && $resValorSeguro->num_rows > 0) {
    $linhaSeguro = $resValorSeguro->fetch_assoc();
    $valorSeguro = (float)$linhaSeguro["valor_seguro"];
}

/* BUSCAR SEGUROS EM FALTA APENAS DO MÊS SELECIONADO */
$sqlSeguros = "
    SELECT 
        c.id,
        c.numero_socio,
        c.nome,
        c.seguro_mes
    FROM clientes c
    LEFT JOIN seguros_pagamentos sp
        ON sp.cliente_id = c.id
        AND sp.ano = ?
        AND sp.estado = 'Pago'
    WHERE c.ativo = 1
    AND c.seguro_mes IS NOT NULL
    AND c.seguro_mes > 0
    AND c.seguro_mes = ?
    AND sp.id IS NULL
    ORDER BY c.numero_socio ASC
";

$stmtSeguros = $mysql->prepare($sqlSeguros);
$stmtSeguros->bind_param("ii", $ano, $mes);
$stmtSeguros->execute();
$segurosEmFalta = $stmtSeguros->get_result();
?>

<?php if ($segurosEmFalta && $segurosEmFalta->num_rows > 0): ?>
    <section class="box alerta-seguros">
        <h2>⚠️ Seguros em falta</h2>

        <p class="nota">
            Estes clientes têm o seguro por pagar no mês selecionado.
        </p>

        <table>
            <thead>
                <tr>
                    <th>Nº Sócio</th>
                    <th>Cliente</th>
                    <th>Mês do seguro</th>
                    <th>Valor</th>
                    <th>Estado</th>
                    <th>Ação</th>
                </tr>
            </thead>

            <tbody>
                <?php while ($seguro = $segurosEmFalta->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo e($seguro["numero_socio"]); ?></td>

                        <td>
                            <strong><?php echo e($seguro["nome"]); ?></strong>
                            <br>
                            <small>
                                <?php echo e($seguro["nome"]); ?> não pagou o seguro.
                            </small>
                        </td>

                        <td><?php echo nomeMes($seguro["seguro_mes"]); ?></td>

                        <td>
                            <?php echo number_format($valorSeguro, 2, ',', '.'); ?>€
                        </td>

                        <td>
                            <span class="estado estado-nao">Não pago</span>
                        </td>

                        <td>
                            <form method="POST" action="marcar_seguro_pago.php">
                                <input type="hidden" name="cliente_id" value="<?php echo $seguro["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">

                                <input 
                                    type="hidden" 
                                    name="voltar_url" 
                                    value="<?php echo basename($_SERVER['PHP_SELF']); ?>?mes=<?php echo $mes; ?>&ano=<?php echo $ano; ?>"
                                >

                                <button type="submit" class="btn-pago">
                                    Já pagou
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </section>
<?php endif; ?>
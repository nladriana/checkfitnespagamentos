<?php
require_once "config.php";
verificarLogin();

$titulo = "Pagamentos";

$mes = isset($_GET["mes"]) ? (int)$_GET["mes"] : (int)date("m");
$ano = isset($_GET["ano"]) ? (int)$_GET["ano"] : (int)date("Y");
$pesquisa = isset($_GET["pesquisa"]) ? trim($_GET["pesquisa"]) : "";
$filtro_estado = isset($_GET["filtro_estado"]) ? trim($_GET["filtro_estado"]) : "todos";

/* GARANTIR TABELA DE EXTRAS */
$mysql->query("
    CREATE TABLE IF NOT EXISTS extras_pagamentos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cliente_id INT NOT NULL,
        mes INT NOT NULL,
        ano INT NOT NULL,
        descricao VARCHAR(100) NOT NULL,
        valor DECIMAL(10,2) NOT NULL,
        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
    )
");

/* VALORES EXTRA */
$valorPilates = 2.00;
$resPilates = $mysql->query("SELECT preco_normal FROM planos WHERE codigo = 'EXTRA' LIMIT 1");

if ($resPilates && $resPilates->num_rows > 0) {
    $rowPilates = $resPilates->fetch_assoc();
    $valorPilates = (float)$rowPilates["preco_normal"];
}

$valorPlanoTreino = 5.00;
$resPlanoTreino = $mysql->query("SELECT preco_normal FROM planos WHERE codigo = 'EXTRA_PT' LIMIT 1");

if ($resPlanoTreino && $resPlanoTreino->num_rows > 0) {
    $rowPlanoTreino = $resPlanoTreino->fetch_assoc();
    $valorPlanoTreino = (float)$rowPlanoTreino["preco_normal"];
}

$pilatesSql = number_format($valorPilates, 2, '.', '');
$planoTreinoSql = number_format($valorPlanoTreino, 2, '.', '');

/* MARCAR PAGAMENTO */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["estado"])) {
    $cliente_id = (int)$_POST["cliente_id"];
    $mes = (int)$_POST["mes"];
    $ano = (int)$_POST["ano"];
    $estado = $_POST["estado"];

    $pesquisaPost = $_POST["pesquisa"] ?? "";
    $filtroPost = $_POST["filtro_estado"] ?? "todos";

    $stmt = $mysql->prepare("
        SELECT 
            c.socio_fundador,
            c.pilates_danca,
            c.plano_treino,
            p.preco_normal,
            p.preco_fundador
        FROM clientes c
        LEFT JOIN planos p ON c.plano_id = p.id
        WHERE c.id = ?
    ");

    $stmt->bind_param("i", $cliente_id);
    $stmt->execute();
    $dados = $stmt->get_result()->fetch_assoc();

    $valor = 0;

    if ($dados) {
        if ((int)$dados["socio_fundador"] === 1) {
            $valor = (float)$dados["preco_fundador"];
        } else {
            $valor = (float)$dados["preco_normal"];
        }

        if ((int)$dados["pilates_danca"] === 1) {
            $valor += $valorPilates;
        }

        if ((int)$dados["plano_treino"] === 1) {
            $valor += $valorPlanoTreino;
        }
    }

    /* SOMAR EXTRAS DO MÊS */
    $stmtExtras = $mysql->prepare("
        SELECT COALESCE(SUM(valor), 0) AS total_extras
        FROM extras_pagamentos
        WHERE cliente_id = ?
        AND mes = ?
        AND ano = ?
    ");

    $stmtExtras->bind_param("iii", $cliente_id, $mes, $ano);
    $stmtExtras->execute();
    $extrasRow = $stmtExtras->get_result()->fetch_assoc();

    $valor += (float)$extrasRow["total_extras"];

    $valor_pago = 0;
    $data_pagamento = null;

    if ($estado === "Pago") {
        $valor_pago = $valor;
        $data_pagamento = date("Y-m-d H:i:s");
    }

    if ($estado === "Parcial") {
        $valor_pago = isset($_POST["valor_pago"]) ? (float)str_replace(',', '.', $_POST["valor_pago"]) : 0;
        $data_pagamento = date("Y-m-d H:i:s");
    }

    if ($estado === "Isento") {
        $valor = 0;
        $valor_pago = 0;
        $data_pagamento = date("Y-m-d H:i:s");
    }

    if ($estado === "Não pago") {
        $valor_pago = 0;
        $data_pagamento = null;
    }

    $sql = "
        INSERT INTO pagamentos 
            (cliente_id, mes, ano, valor, valor_pago, estado, data_pagamento)
        VALUES 
            (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            valor = VALUES(valor),
            valor_pago = VALUES(valor_pago),
            estado = VALUES(estado),
            data_pagamento = VALUES(data_pagamento)
    ";

    $stmt = $mysql->prepare($sql);
    $stmt->bind_param("iiiddss", $cliente_id, $mes, $ano, $valor, $valor_pago, $estado, $data_pagamento);
    $stmt->execute();

    header("Location: pagamentos.php?mes=$mes&ano=$ano&pesquisa=" . urlencode($pesquisaPost) . "&filtro_estado=" . urlencode($filtroPost));
    exit();
}

/* BUSCAR CLIENTES */
$sqlBase = "
    SELECT 
        c.id,
        c.numero_socio,
        c.nome,
        c.socio_fundador,
        c.pilates_danca,
        c.plano_treino,
        c.seguro_mes,
        p.nome AS plano,
        p.preco_normal,
        p.preco_fundador,
        COALESCE(pg.estado, 'Não pago') AS estado,
        COALESCE(pg.valor_pago, 0) AS valor_pago,
        sp.id AS seguro_pago,
        COALESCE(ex.total_extras, 0) AS total_extras,
        COALESCE(ex.extras_desc, '') AS extras_desc,
        CASE 
            WHEN c.socio_fundador = 1 THEN COALESCE(p.preco_fundador, 0)
            ELSE COALESCE(p.preco_normal, 0)
        END 
        + CASE 
            WHEN c.pilates_danca = 1 THEN $pilatesSql
            ELSE 0
        END
        + CASE 
            WHEN c.plano_treino = 1 THEN $planoTreinoSql
            ELSE 0
        END
        + COALESCE(ex.total_extras, 0) AS valor_mensal
    FROM clientes c
    LEFT JOIN planos p ON c.plano_id = p.id
    LEFT JOIN pagamentos pg 
        ON pg.cliente_id = c.id 
        AND pg.mes = ? 
        AND pg.ano = ?
    LEFT JOIN seguros_pagamentos sp
        ON sp.cliente_id = c.id
        AND sp.ano = ?
        AND sp.estado = 'Pago'
    LEFT JOIN (
        SELECT 
            cliente_id,
            SUM(valor) AS total_extras,
            GROUP_CONCAT(CONCAT(descricao, ' - ', valor, '€') SEPARATOR ' | ') AS extras_desc
        FROM extras_pagamentos
        WHERE mes = ?
        AND ano = ?
        GROUP BY cliente_id
    ) ex ON ex.cliente_id = c.id
    WHERE c.ativo = 1
";

if ($pesquisa !== "") {
    $termo = "%" . $pesquisa . "%";

    $stmt = $mysql->prepare($sqlBase . "
        AND (
            c.nome LIKE ?
            OR CAST(c.numero_socio AS CHAR) LIKE ?
        )
        ORDER BY c.numero_socio ASC
    ");

    $stmt->bind_param("iiiiiss", $mes, $ano, $ano, $mes, $ano, $termo, $termo);
} else {
    $stmt = $mysql->prepare($sqlBase . "
        ORDER BY c.numero_socio ASC
    ");

    $stmt->bind_param("iiiii", $mes, $ano, $ano, $mes, $ano);
}

$stmt->execute();
$clientes = $stmt->get_result();

$voltarUrl = "pagamentos.php?mes=" . $mes . "&ano=" . $ano . "&pesquisa=" . urlencode($pesquisa) . "&filtro_estado=" . urlencode($filtro_estado);

require_once "header.php";
?>

<h1>Pagamentos</h1>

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

    <input 
        type="text" 
        name="pesquisa" 
        placeholder="Pesquisar cliente..."
        value="<?php echo e($pesquisa); ?>"
    >

    <select name="filtro_estado">
        <option value="todos" <?php if ($filtro_estado === "todos") echo "selected"; ?>>Todos</option>
        <option value="em_divida" <?php if ($filtro_estado === "em_divida") echo "selected"; ?>>Só em dívida</option>
        <option value="Pago" <?php if ($filtro_estado === "Pago") echo "selected"; ?>>Pagos</option>
        <option value="Não pago" <?php if ($filtro_estado === "Não pago") echo "selected"; ?>>Não pagos</option>
        <option value="Parcial" <?php if ($filtro_estado === "Parcial") echo "selected"; ?>>Parciais</option>
        <option value="Isento" <?php if ($filtro_estado === "Isento") echo "selected"; ?>>Isentos</option>
    </select>

    <button type="submit">Filtrar</button>

    <a href="pagamentos.php?mes=<?php echo $mes; ?>&ano=<?php echo $ano; ?>" class="btn-limpar">
        Limpar
    </a>
</form>

<h2><?php echo nomeMes($mes) . " de " . $ano; ?></h2>

<section class="box pagamentos-box">
    <div class="tabela-scroll">
        <table class="pagamentos-table">
            <thead>
                <tr>
                    <th>Nº Sócio</th>
                    <th>Nome</th>
                    <th>Plano</th>
                    <th>Tipo</th>
                    <th>Valor</th>
                    <th>Extras</th>
                    <th>Pago</th>
                    <th>Estado</th>
                    <th>Seguro</th>
                    <th>Ações rápidas</th>
                </tr>
            </thead>

            <tbody>
                <?php 
                $mostrados = 0;

                while ($cliente = $clientes->fetch_assoc()): 
                    $estadoAtual = $cliente["estado"];

                    if ($filtro_estado === "em_divida" && !in_array($estadoAtual, ["Não pago", "Parcial"])) {
                        continue;
                    }

                    if ($filtro_estado !== "todos" && $filtro_estado !== "em_divida" && $estadoAtual !== $filtro_estado) {
                        continue;
                    }

                    $mostrados++;
                ?>

                    <tr>
                        <td><?php echo e($cliente["numero_socio"]); ?></td>

                        <td>
                            <strong><?php echo e($cliente["nome"]); ?></strong>
                            <br>
                            <a href="historico_cliente.php?id=<?php echo $cliente["id"]; ?>&ano=<?php echo $ano; ?>" class="btn-historico">
                                Ver histórico
                            </a>
                        </td>

                        <td>
                            <?php echo e($cliente["plano"] ?? "Sem plano"); ?>

                            <?php if ((int)$cliente["pilates_danca"] === 1): ?>
                                <br><small>+ Pilates/Dança</small>
                            <?php endif; ?>

                            <?php if ((int)$cliente["plano_treino"] === 1): ?>
                                <br><small>+ Plano de Treino</small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <form method="POST" action="toggle_fundador.php" class="form-tipo">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="pesquisa" value="<?php echo e($pesquisa); ?>">
                                <input type="hidden" name="filtro_estado" value="<?php echo e($filtro_estado); ?>">

                                <?php if ((int)$cliente["socio_fundador"] === 1): ?>
                                    <button type="submit" class="btn-tipo fundador">
                                        Fundador
                                    </button>
                                <?php else: ?>
                                    <button type="submit" class="btn-tipo normal">
                                        Normal
                                    </button>
                                <?php endif; ?>
                            </form>
                        </td>

                        <td>
                            <strong>
                                <?php echo number_format((float)$cliente["valor_mensal"], 2, ',', '.'); ?>€
                            </strong>
                        </td>

                        <td class="extras-coluna">
                            <?php if ((float)$cliente["total_extras"] > 0): ?>
                                <strong class="extra-total">
                                    +<?php echo number_format((float)$cliente["total_extras"], 2, ',', '.'); ?>€
                                </strong>

                                <small>
                                    <?php echo e($cliente["extras_desc"]); ?>
                                </small>

                                <form method="POST" action="adicionar_extra.php" onsubmit="return confirm('Queres apagar os extras deste cliente neste mês?');">
                                    <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                    <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                    <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                    <input type="hidden" name="acao" value="apagar_extras">
                                    <input type="hidden" name="voltar_url" value="<?php echo e($voltarUrl); ?>">
                                    <button type="submit" class="btn-apagar-extra">Limpar</button>
                                </form>
                            <?php endif; ?>

                            <form method="POST" action="adicionar_extra.php" class="form-extra">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="acao" value="adicionar">
                                <input type="hidden" name="voltar_url" value="<?php echo e($voltarUrl); ?>">

                                <input type="text" name="descricao" placeholder="Ex: Proteína">
                                <input type="number" step="0.01" name="valor" placeholder="€">
                                <button type="submit" class="btn-extra">+</button>
                            </form>
                        </td>

                        <td><?php echo number_format((float)$cliente["valor_pago"], 2, ',', '.'); ?>€</td>

                        <td>
                            <?php
                            $classe = "estado-nao";

                            if ($cliente["estado"] === "Pago") {
                                $classe = "estado-pago";
                            }

                            if ($cliente["estado"] === "Parcial") {
                                $classe = "estado-parcial";
                            }

                            if ($cliente["estado"] === "Isento") {
                                $classe = "estado-isento";
                            }
                            ?>

                            <span class="estado <?php echo $classe; ?>">
                                <?php echo e($cliente["estado"]); ?>
                            </span>
                        </td>

                        <td>
                            <?php if (empty($cliente["seguro_mes"])): ?>

                                <span class="estado estado-isento">Sem mês</span>

                            <?php else: ?>

                                <form method="POST" action="marcar_seguro_pago.php">
                                    <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                    <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                    <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                    <input type="hidden" name="voltar_url" value="<?php echo e($voltarUrl); ?>">

                                    <?php if (!empty($cliente["seguro_pago"])): ?>
                                        <button type="submit" class="btn-seguro-pago">
                                            Pago
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" class="btn-seguro">
                                            Seguro pago
                                        </button>
                                    <?php endif; ?>

                                    <small><?php echo nomeMes($cliente["seguro_mes"]); ?></small>
                                </form>

                            <?php endif; ?>
                        </td>

                        <td class="acoes">
                            <form method="POST">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="pesquisa" value="<?php echo e($pesquisa); ?>">
                                <input type="hidden" name="filtro_estado" value="<?php echo e($filtro_estado); ?>">
                                <input type="hidden" name="estado" value="Pago">
                                <button type="submit" class="btn-pago">Pago</button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="pesquisa" value="<?php echo e($pesquisa); ?>">
                                <input type="hidden" name="filtro_estado" value="<?php echo e($filtro_estado); ?>">
                                <input type="hidden" name="estado" value="Não pago">
                                <button type="submit" class="btn-nao">Não pago</button>
                            </form>

                            <form method="POST" class="parcial">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="pesquisa" value="<?php echo e($pesquisa); ?>">
                                <input type="hidden" name="filtro_estado" value="<?php echo e($filtro_estado); ?>">
                                <input type="hidden" name="estado" value="Parcial">
                                <input type="number" step="0.01" name="valor_pago" placeholder="€">
                                <button type="submit" class="btn-parcial">Parcial</button>
                            </form>

                            <form method="POST">
                                <input type="hidden" name="cliente_id" value="<?php echo $cliente["id"]; ?>">
                                <input type="hidden" name="mes" value="<?php echo $mes; ?>">
                                <input type="hidden" name="ano" value="<?php echo $ano; ?>">
                                <input type="hidden" name="pesquisa" value="<?php echo e($pesquisa); ?>">
                                <input type="hidden" name="filtro_estado" value="<?php echo e($filtro_estado); ?>">
                                <input type="hidden" name="estado" value="Isento">
                                <button type="submit" class="btn-isento">Isento</button>
                            </form>
                        </td>
                    </tr>

                <?php endwhile; ?>

                <?php if ($mostrados === 0): ?>
                    <tr>
                        <td colspan="10">
                            Nenhum cliente encontrado com estes filtros.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

</main>
</body>
</html>
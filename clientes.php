<?php
require_once "config.php";
verificarLogin();

$titulo = "Clientes";

$mensagem = "";
$erro = "";
$anoAtual = (int)date("Y");

/* Garante que a coluna plano_treino existe */
$checkColuna = $mysql->query("SHOW COLUMNS FROM clientes LIKE 'plano_treino'");
if ($checkColuna && $checkColuna->num_rows === 0) {
    $mysql->query("ALTER TABLE clientes ADD COLUMN plano_treino TINYINT(1) NOT NULL DEFAULT 0");
}

if (!function_exists("seguroPagoCliente")) {
    function seguroPagoCliente($mysql, $cliente_id, $ano) {
        $stmt = $mysql->prepare("
            SELECT id
            FROM seguros_pagamentos
            WHERE cliente_id = ?
            AND ano = ?
            AND estado = 'Pago'
            LIMIT 1
        ");

        $stmt->bind_param("ii", $cliente_id, $ano);
        $stmt->execute();
        $resultado = $stmt->get_result();

        return $resultado && $resultado->num_rows > 0;
    }
}

/* VALOR PILATES/DANÇA */
$valorPilates = 2.00;
$resPilates = $mysql->query("SELECT preco_normal FROM planos WHERE codigo = 'EXTRA' LIMIT 1");

if ($resPilates && $resPilates->num_rows > 0) {
    $rowPilates = $resPilates->fetch_assoc();
    $valorPilates = (float)$rowPilates["preco_normal"];
}

/* VALOR PLANO DE TREINO */
$valorPlanoTreino = 5.00;
$resPlanoTreino = $mysql->query("SELECT preco_normal FROM planos WHERE codigo = 'EXTRA_PT' LIMIT 1");

if ($resPlanoTreino && $resPlanoTreino->num_rows > 0) {
    $rowPlanoTreino = $resPlanoTreino->fetch_assoc();
    $valorPlanoTreino = (float)$rowPlanoTreino["preco_normal"];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* ADICIONAR CLIENTE */
    if (isset($_POST["adicionar_cliente"])) {
        $numero = (int)$_POST["numero_socio"];
        $nome = trim($_POST["nome"]);
        $plano_id = !empty($_POST["plano_id"]) ? (int)$_POST["plano_id"] : null;
        $pilates_danca = isset($_POST["pilates_danca"]) ? 1 : 0;
        $plano_treino = isset($_POST["plano_treino"]) ? 1 : 0;
        $socio_fundador = isset($_POST["socio_fundador"]) ? 1 : 0;
        $seguro_mes = !empty($_POST["seguro_mes"]) ? (int)$_POST["seguro_mes"] : null;

        if ($numero > 0 && $nome !== "") {
            $stmt = $mysql->prepare("
                INSERT INTO clientes 
                (numero_socio, nome, plano_id, pilates_danca, plano_treino, socio_fundador, seguro_mes, ativo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");

            $stmt->bind_param(
                "isiiiii",
                $numero,
                $nome,
                $plano_id,
                $pilates_danca,
                $plano_treino,
                $socio_fundador,
                $seguro_mes
            );

            if ($stmt->execute()) {
                $mensagem = "Cliente adicionado com sucesso.";
            } else {
                $erro = "Erro ao adicionar cliente. O número de sócio pode já existir.";
            }
        } else {
            $erro = "Preenche o número de sócio e o nome.";
        }
    }

    /* GUARDAR TODOS OS CLIENTES */
    if (isset($_POST["guardar_todos"]) && isset($_POST["clientes"])) {
        foreach ($_POST["clientes"] as $id => $dados) {
            $id = (int)$id;

            $nome = trim($dados["nome"] ?? "");
            $plano_id = !empty($dados["plano_id"]) ? (int)$dados["plano_id"] : null;
            $socio_fundador = isset($dados["socio_fundador"]) ? 1 : 0;
            $pilates_danca = isset($dados["pilates_danca"]) ? 1 : 0;
            $plano_treino = isset($dados["plano_treino"]) ? 1 : 0;
            $seguro_mes = !empty($dados["seguro_mes"]) ? (int)$dados["seguro_mes"] : null;
            $ativo = isset($dados["ativo"]) ? 1 : 0;

            if ($nome !== "") {
                $stmt = $mysql->prepare("
                    UPDATE clientes 
                    SET 
                        nome = ?, 
                        plano_id = ?, 
                        socio_fundador = ?, 
                        pilates_danca = ?, 
                        plano_treino = ?,
                        seguro_mes = ?, 
                        ativo = ?
                    WHERE id = ?
                ");

                $stmt->bind_param(
                    "siiiiiii",
                    $nome,
                    $plano_id,
                    $socio_fundador,
                    $pilates_danca,
                    $plano_treino,
                    $seguro_mes,
                    $ativo,
                    $id
                );

                $stmt->execute();
            }
        }

        $mensagem = "Todas as alterações foram guardadas com sucesso.";
    }

    /* APAGAR / DESATIVAR CLIENTE */
    if (isset($_POST["apagar_cliente"])) {
        $id = (int)$_POST["cliente_id"];

        $stmt = $mysql->prepare("UPDATE clientes SET ativo = 0 WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $mensagem = "Cliente apagado/desativado com sucesso.";
        } else {
            $erro = "Erro ao apagar cliente.";
        }
    }
}

/* PLANOS */
$planos = $mysql->query("
    SELECT * 
    FROM planos 
    WHERE 
        codigo IN ('T1','T2','T3','T4','T5','T6','PTD','PT2','PT3')
        OR (
            codigo LIKE 'SERV_%'
            AND categoria IN ('TREINOS', 'PT')
        )
    ORDER BY 
        CASE
            WHEN codigo = 'T1' THEN 1
            WHEN codigo = 'T2' THEN 2
            WHEN codigo = 'T3' THEN 3
            WHEN codigo = 'T4' THEN 4
            WHEN codigo = 'T5' THEN 5
            WHEN codigo = 'T6' THEN 6

            WHEN categoria = 'TREINOS' AND codigo LIKE 'SERV_%' THEN 7

            WHEN codigo = 'PTD' THEN 8
            WHEN codigo = 'PT2' THEN 9
            WHEN codigo = 'PT3' THEN 10

            WHEN categoria = 'PT' AND codigo LIKE 'SERV_%' THEN 11

            ELSE 99
        END,
        nome ASC
");

$listaPlanos = [];

while ($p = $planos->fetch_assoc()) {
    $listaPlanos[] = $p;
}

/* PESQUISA */
$pesquisa = isset($_GET["pesquisa"]) ? trim($_GET["pesquisa"]) : "";

if ($pesquisa !== "") {
    $termo = "%" . $pesquisa . "%";

    $stmt = $mysql->prepare("
        SELECT 
            c.*, 
            p.nome AS plano_nome,
            p.preco_normal,
            p.preco_fundador
        FROM clientes c
        LEFT JOIN planos p ON c.plano_id = p.id
        WHERE c.ativo = 1
        AND (
            c.nome LIKE ?
            OR CAST(c.numero_socio AS CHAR) LIKE ?
        )
        ORDER BY c.numero_socio ASC
    ");

    $stmt->bind_param("ss", $termo, $termo);
    $stmt->execute();
    $clientes = $stmt->get_result();

} else {
    $clientes = $mysql->query("
        SELECT 
            c.*, 
            p.nome AS plano_nome,
            p.preco_normal,
            p.preco_fundador
        FROM clientes c
        LEFT JOIN planos p ON c.plano_id = p.id
        WHERE c.ativo = 1
        ORDER BY c.numero_socio ASC
    ");
}

require_once "header.php";
?>

<h1>Clientes</h1>

<?php if ($mensagem): ?>
    <div class="alert sucesso"><?php echo e($mensagem); ?></div>
<?php endif; ?>

<?php if ($erro): ?>
    <div class="alert erro"><?php echo e($erro); ?></div>
<?php endif; ?>

<section class="box">
    <h2>Pesquisar cliente</h2>

    <form method="GET" action="clientes.php" class="filtros">
        <input 
            type="text" 
            name="pesquisa" 
            placeholder="Pesquisar por nome ou nº de sócio..."
            value="<?php echo e($pesquisa); ?>"
        >

        <button type="submit">Pesquisar</button>

        <a href="clientes.php" class="btn-limpar">Limpar</a>
    </form>
</section>

<section class="box">
    <h2>Adicionar cliente</h2>

    <form method="POST" class="form-grid">
        <input 
            type="number" 
            name="numero_socio" 
            placeholder="Nº Sócio" 
            required
        >

        <input 
            type="text" 
            name="nome" 
            placeholder="Nome do cliente" 
            required
        >

        <select name="plano_id">
            <option value="">Escolher plano</option>

            <?php foreach ($listaPlanos as $plano): ?>
                <option value="<?php echo $plano["id"]; ?>">
                    <?php echo e($plano["nome"]); ?>
                    — Normal: <?php echo number_format((float)$plano["preco_normal"], 2, ',', '.'); ?>€
                    | Fundador: <?php echo number_format((float)$plano["preco_fundador"], 2, ',', '.'); ?>€
                </option>
            <?php endforeach; ?>
        </select>

        <label class="check">
            <input type="checkbox" name="socio_fundador">
            Sócio Fundador
        </label>

        <label class="check">
            <input type="checkbox" name="pilates_danca">
            Pilates/Dança +<?php echo number_format($valorPilates, 2, ',', '.'); ?>€
        </label>

        <label class="check">
            <input type="checkbox" name="plano_treino">
            Plano de Treino +<?php echo number_format($valorPlanoTreino, 2, ',', '.'); ?>€
        </label>

        <select name="seguro_mes">
            <option value="">Mês do seguro</option>

            <?php for ($i = 1; $i <= 12; $i++): ?>
                <option value="<?php echo $i; ?>">
                    <?php echo nomeMes($i); ?>
                </option>
            <?php endfor; ?>
        </select>

        <button type="submit" name="adicionar_cliente">
            Adicionar
        </button>
    </form>
</section>

<section class="box">
    <h2>Lista de clientes</h2>

    <?php if ($pesquisa !== ""): ?>
        <p class="nota">
            Pesquisa por: <strong><?php echo e($pesquisa); ?></strong>
        </p>
    <?php endif; ?>

    <?php if ($clientes && $clientes->num_rows > 0): ?>

        <form method="POST" id="formGuardarTodos"></form>

        <div class="guardar-todos-area">
            <button 
                type="submit" 
                name="guardar_todos" 
                class="btn-guardar-todos"
                form="formGuardarTodos"
            >
                Guardar todas as alterações
            </button>
        </div>

        <div class="tabela-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Nº Sócio</th>
                        <th>Nome</th>
                        <th>Plano</th>
                        <th>Sócio Fundador</th>
                        <th>Pilates/Dança</th>
                        <th>Plano de Treino</th>
                        <th>Mês Seguro</th>
                        <th>Seguro</th>
                        <th>Valor Mensal</th>
                        <th>Ativo</th>
                        <th>Apagar</th>
                    </tr>
                </thead>

                <tbody>
                    <?php while ($cliente = $clientes->fetch_assoc()): ?>
                        <?php
                            $precoBase = 0;

                            if ((int)$cliente["socio_fundador"] === 1) {
                                $precoBase = (float)$cliente["preco_fundador"];
                            } else {
                                $precoBase = (float)$cliente["preco_normal"];
                            }

                            $valorMensal = $precoBase;

                            if ((int)$cliente["pilates_danca"] === 1) {
                                $valorMensal += $valorPilates;
                            }

                            if ((int)$cliente["plano_treino"] === 1) {
                                $valorMensal += $valorPlanoTreino;
                            }

                            $idCliente = (int)$cliente["id"];
                            $seguroPago = seguroPagoCliente($mysql, $idCliente, $anoAtual);
                        ?>

                        <tr>
                            <td><?php echo e($cliente["numero_socio"]); ?></td>

                            <td>
                                <input 
                                    type="text" 
                                    name="clientes[<?php echo $idCliente; ?>][nome]" 
                                    value="<?php echo e($cliente["nome"]); ?>"
                                    form="formGuardarTodos"
                                >
                            </td>

                            <td>
                                <select 
                                    name="clientes[<?php echo $idCliente; ?>][plano_id]"
                                    form="formGuardarTodos"
                                >
                                    <option value="">Sem plano</option>

                                    <?php foreach ($listaPlanos as $plano): ?>
                                        <option 
                                            value="<?php echo $plano["id"]; ?>"
                                            <?php if ((int)$cliente["plano_id"] === (int)$plano["id"]) echo "selected"; ?>
                                        >
                                            <?php echo e($plano["nome"]); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>

                            <td>
                                <input 
                                    type="checkbox" 
                                    name="clientes[<?php echo $idCliente; ?>][socio_fundador]"
                                    form="formGuardarTodos"
                                    <?php if ((int)$cliente["socio_fundador"] === 1) echo "checked"; ?>
                                >
                            </td>

                            <td>
                                <input 
                                    type="checkbox" 
                                    name="clientes[<?php echo $idCliente; ?>][pilates_danca]"
                                    form="formGuardarTodos"
                                    <?php if ((int)$cliente["pilates_danca"] === 1) echo "checked"; ?>
                                >
                            </td>

                            <td>
                                <input 
                                    type="checkbox" 
                                    name="clientes[<?php echo $idCliente; ?>][plano_treino]"
                                    form="formGuardarTodos"
                                    <?php if ((int)$cliente["plano_treino"] === 1) echo "checked"; ?>
                                >
                            </td>

                            <td>
                                <select 
                                    name="clientes[<?php echo $idCliente; ?>][seguro_mes]"
                                    form="formGuardarTodos"
                                >
                                    <option value="">Sem mês</option>

                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option 
                                            value="<?php echo $i; ?>"
                                            <?php if ((int)$cliente["seguro_mes"] === $i) echo "selected"; ?>
                                        >
                                            <?php echo nomeMes($i); ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </td>

                            <td>
                                <?php if (empty($cliente["seguro_mes"])): ?>

                                    <span class="estado estado-isento">Sem mês</span>

                                <?php else: ?>

                                    <form method="POST" action="marcar_seguro_pago.php">
                                        <input type="hidden" name="cliente_id" value="<?php echo $idCliente; ?>">
                                        <input type="hidden" name="mes" value="<?php echo date("m"); ?>">
                                        <input type="hidden" name="ano" value="<?php echo $anoAtual; ?>">
                                        <input 
                                            type="hidden" 
                                            name="voltar_url" 
                                            value="clientes.php?pesquisa=<?php echo urlencode($pesquisa); ?>"
                                        >

                                        <?php if ($seguroPago): ?>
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

                            <td>
                                <strong>
                                    <?php echo number_format($valorMensal, 2, ',', '.'); ?>€
                                </strong>
                            </td>

                            <td>
                                <input 
                                    type="checkbox" 
                                    name="clientes[<?php echo $idCliente; ?>][ativo]"
                                    form="formGuardarTodos"
                                    <?php if ((int)$cliente["ativo"] === 1) echo "checked"; ?>
                                >
                            </td>

                            <td>
                                <form method="POST" onsubmit="return confirm('Tens a certeza que queres apagar este cliente?');">
                                    <input type="hidden" name="cliente_id" value="<?php echo $idCliente; ?>">
                                    <button 
                                        type="submit" 
                                        name="apagar_cliente" 
                                        class="btn-apagar"
                                    >
                                        Apagar
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>

        <p class="nota">
            Nenhum cliente encontrado.
        </p>

    <?php endif; ?>
</section>

</main>
</body>
</html>
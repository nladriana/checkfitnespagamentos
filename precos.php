<?php
require_once "config.php";
verificarLogin();

$titulo = "Tabela de Preços";
$mensagem = "";
$erro = "";

/* GARANTIR COLUNA CATEGORIA */
$checkCategoria = $mysql->query("SHOW COLUMNS FROM planos LIKE 'categoria'");

if ($checkCategoria && $checkCategoria->num_rows === 0) {
    $mysql->query("ALTER TABLE planos ADD COLUMN categoria VARCHAR(30) NULL");
}

function precoNumero($valor) {
    $valor = str_replace(',', '.', trim($valor));
    return is_numeric($valor) ? (float)$valor : 0;
}

function atualizarPlano($mysql, $codigo, $nome, $precoNormal, $precoFundador = null, $categoria = null) {
    if ($precoFundador === null) {
        $precoFundador = $precoNormal;
    }

    $preco = $precoNormal;

    $stmt = $mysql->prepare("SELECT id FROM planos WHERE codigo = ? LIMIT 1");
    $stmt->bind_param("s", $codigo);
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($resultado && $resultado->num_rows > 0) {
        $plano = $resultado->fetch_assoc();
        $id = (int)$plano["id"];

        $stmt = $mysql->prepare("
            UPDATE planos 
            SET nome = ?, preco = ?, preco_normal = ?, preco_fundador = ?, categoria = ?
            WHERE id = ?
        ");

        $stmt->bind_param("sdddsi", $nome, $preco, $precoNormal, $precoFundador, $categoria, $id);
        return $stmt->execute();
    } else {
        $stmt = $mysql->prepare("
            INSERT INTO planos 
            (codigo, nome, preco, preco_normal, preco_fundador, categoria)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("ssddds", $codigo, $nome, $preco, $precoNormal, $precoFundador, $categoria);
        return $stmt->execute();
    }
}

/* GARANTIR QUE OS EXTRAS EXISTEM */
$checkExtra = $mysql->query("SELECT id FROM planos WHERE codigo = 'EXTRA' LIMIT 1");

if ($checkExtra && $checkExtra->num_rows === 0) {
    atualizarPlano($mysql, "EXTRA", "PILATES/DANÇA", 2.00, 2.00, "EXTRA");
}

$checkExtraPT = $mysql->query("SELECT id FROM planos WHERE codigo = 'EXTRA_PT' LIMIT 1");

if ($checkExtraPT && $checkExtraPT->num_rows === 0) {
    atualizarPlano($mysql, "EXTRA_PT", "PLANO DE TREINO", 5.00, 5.00, "EXTRA");
}

/* ADICIONAR SERVIÇO NOVO */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["adicionar_servico"])) {
    $nomeServico = trim($_POST["nome_servico"] ?? "");
    $precoServico = precoNumero($_POST["preco_servico"] ?? 0);
    $precoFundadorServico = precoNumero($_POST["preco_fundador_servico"] ?? $precoServico);
    $categoriaServico = trim($_POST["categoria_servico"] ?? "OUTROS");

    if ($nomeServico !== "" && $precoServico >= 0) {
        $codigoServico = "SERV_" . strtoupper(substr(md5(uniqid('', true)), 0, 8));

        if ($categoriaServico !== "TREINOS") {
            $precoFundadorServico = $precoServico;
        }

        $stmt = $mysql->prepare("
            INSERT INTO planos 
            (codigo, nome, preco, preco_normal, preco_fundador, categoria)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "ssddds",
            $codigoServico,
            $nomeServico,
            $precoServico,
            $precoServico,
            $precoFundadorServico,
            $categoriaServico
        );

        if ($stmt->execute()) {
            $mensagem = "Serviço adicionado com sucesso.";
        } else {
            $erro = "Erro ao adicionar serviço.";
        }
    } else {
        $erro = "Preenche o nome do serviço e um preço válido.";
    }
}

/* APAGAR SERVIÇO ADICIONADO */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["apagar_servico"])) {
    $idServico = (int)$_POST["apagar_servico"];

    $stmt = $mysql->prepare("
        DELETE FROM planos 
        WHERE id = ? 
        AND codigo LIKE 'SERV_%'
    ");

    $stmt->bind_param("i", $idServico);

    if ($stmt->execute()) {
        $mensagem = "Serviço apagado com sucesso.";
    } else {
        $erro = "Erro ao apagar serviço.";
    }
}

/* ATUALIZAR VALORES */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["atualizar_precos"])) {
    $precos = $_POST["precos"] ?? [];

    $nomesPlanos = [
        "T1" => ["TREINO 1X SEMANA", "TREINOS"],
        "T2" => ["TREINO 2X SEMANA", "TREINOS"],
        "T3" => ["TREINO 3X SEMANA", "TREINOS"],
        "T4" => ["TREINO 4X SEMANA", "TREINOS"],
        "T5" => ["TREINO 5X SEMANA", "TREINOS"],
        "T6" => ["TREINO 6X SEMANA", "TREINOS"],

        "PTD" => ["PT DUO", "PT"],
        "PT2" => ["PT 2X SEMANA", "PT"],
        "PT3" => ["PT 3X SEMANA", "PT"],

        "EXTRA" => ["PILATES/DANÇA", "EXTRA"],
        "EXTRA_PT" => ["PLANO DE TREINO", "EXTRA"],

        "S" => ["SEGURO", "OUTROS"],
        "AV_TG" => ["TREINO EM GRUPO AVULSO", "AVULSOS"],
        "AV_AE" => ["AULAS ESPECIAIS AVULSO", "AVULSOS"],

        "CAF" => ["CAFÉ", "CONSUMIVEIS"],
        "AG05" => ["ÁGUA 0.5L", "CONSUMIVEIS"],
        "AG15" => ["ÁGUA 1.5L", "CONSUMIVEIS"]
    ];

    foreach ($nomesPlanos as $codigo => $dadosPlano) {
        if (isset($precos[$codigo])) {
            $nome = $dadosPlano[0];
            $categoria = $dadosPlano[1];

            $precoNormal = precoNumero($precos[$codigo]["normal"] ?? 0);
            $precoFundador = isset($precos[$codigo]["fundador"])
                ? precoNumero($precos[$codigo]["fundador"])
                : $precoNormal;

            atualizarPlano($mysql, $codigo, $nome, $precoNormal, $precoFundador, $categoria);
        }
    }

    if (isset($_POST["servicos"]) && is_array($_POST["servicos"])) {
        foreach ($_POST["servicos"] as $id => $dados) {
            $id = (int)$id;
            $nome = trim($dados["nome"] ?? "");
            $preco = precoNumero($dados["preco"] ?? 0);
            $precoFundador = precoNumero($dados["preco_fundador"] ?? $preco);
            $categoria = trim($dados["categoria"] ?? "OUTROS");

            if ($categoria !== "TREINOS") {
                $precoFundador = $preco;
            }

            if ($nome !== "" && $preco >= 0) {
                $stmt = $mysql->prepare("
                    UPDATE planos
                    SET nome = ?, preco = ?, preco_normal = ?, preco_fundador = ?, categoria = ?
                    WHERE id = ?
                    AND codigo LIKE 'SERV_%'
                ");

                $stmt->bind_param("sdddsi", $nome, $preco, $preco, $precoFundador, $categoria, $id);
                $stmt->execute();
            }
        }
    }

    $mensagem = "Valores atualizados com sucesso.";
}

/* BUSCAR VALORES ATUAIS */
$precosAtuais = [];

$resultado = $mysql->query("
    SELECT id, codigo, nome, preco, preco_normal, preco_fundador, categoria
    FROM planos
    ORDER BY id ASC
");

while ($row = $resultado->fetch_assoc()) {
    if (!isset($precosAtuais[$row["codigo"]])) {
        $precosAtuais[$row["codigo"]] = $row;
    }
}

function valorPreco($precosAtuais, $codigo, $campo, $padrao) {
    if (isset($precosAtuais[$codigo]) && $precosAtuais[$codigo][$campo] !== null) {
        return (float)$precosAtuais[$codigo][$campo];
    }

    return $padrao;
}

function inputValor($valor) {
    return number_format((float)$valor, 2, '.', '');
}

function buscarServicos($mysql, $categoria) {
    $stmt = $mysql->prepare("
        SELECT id, codigo, nome, preco_normal, preco_fundador, categoria
        FROM planos
        WHERE codigo LIKE 'SERV_%'
        AND categoria = ?
        ORDER BY nome ASC
    ");

    $stmt->bind_param("s", $categoria);
    $stmt->execute();

    return $stmt->get_result();
}

function mostrarServicosAdicionados($mysql, $categoria, $mostrarFundador = false) {
    $servicos = buscarServicos($mysql, $categoria);

    if ($servicos && $servicos->num_rows > 0): ?>
        <table class="tabela-precos">
            <thead>
                <tr>
                    <th>Serviço</th>
                    <th>Preço</th>
                    <?php if ($mostrarFundador): ?>
                        <th>Preço sócio fundador</th>
                    <?php endif; ?>
                    <th>Ação</th>
                </tr>
            </thead>

            <tbody>
                <?php while ($servico = $servicos->fetch_assoc()): ?>
                    <tr>
                        <td>
                            <input 
                                type="text" 
                                name="servicos[<?php echo $servico["id"]; ?>][nome]" 
                                value="<?php echo e($servico["nome"]); ?>"
                                form="formPrecos"
                            >

                            <input 
                                type="hidden" 
                                name="servicos[<?php echo $servico["id"]; ?>][categoria]" 
                                value="<?php echo e($categoria); ?>"
                                form="formPrecos"
                            >
                        </td>

                        <td>
                            <input 
                                type="number" 
                                step="0.01" 
                                name="servicos[<?php echo $servico["id"]; ?>][preco]" 
                                value="<?php echo inputValor($servico["preco_normal"]); ?>"
                                form="formPrecos"
                            >
                        </td>

                        <?php if ($mostrarFundador): ?>
                            <td>
                                <input 
                                    type="number" 
                                    step="0.01" 
                                    name="servicos[<?php echo $servico["id"]; ?>][preco_fundador]" 
                                    value="<?php echo inputValor($servico["preco_fundador"]); ?>"
                                    form="formPrecos"
                                >
                            </td>
                        <?php endif; ?>

                        <td>
                            <button 
                                type="submit" 
                                name="apagar_servico" 
                                value="<?php echo $servico["id"]; ?>" 
                                class="btn-apagar"
                                form="formPrecos"
                                onclick="return confirm('Tens a certeza que queres apagar este serviço?');"
                            >
                                Apagar
                            </button>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    <?php endif;
}

require_once "header.php";
?>

<h1>Tabela de Preços</h1>

<?php if ($mensagem): ?>
    <div class="alert sucesso"><?php echo e($mensagem); ?></div>
<?php endif; ?>

<?php if ($erro): ?>
    <div class="alert erro"><?php echo e($erro); ?></div>
<?php endif; ?>

<form method="POST" id="formPrecos"></form>

<section class="box precos-box">
    <div class="precos-header">
        <h2>CHECK FITNESS EPICENTER</h2>
        <p>Atualização da tabela de preços</p>
    </div>

    <div class="guardar-todos-area">
        <button type="submit" name="atualizar_precos" class="btn-guardar-todos" form="formPrecos">
            Atualizar valores
        </button>
    </div>

    <h2>Treinos em grupo</h2>
    <h3>Com frequência semanal — preço mensal</h3>

    <table class="tabela-precos">
        <thead>
            <tr>
                <th>Frequência</th>
                <th>Preço normal</th>
                <th>Preço sócio fundador</th>
            </tr>
        </thead>

        <tbody>
            <?php
            $treinos = [
                ["T1", "Treino 1x por semana", 29.90, 20.50],
                ["T2", "Treino 2x por semana", 34.90, 28.50],
                ["T3", "Treino 3x por semana", 39.90, 33.50],
                ["T4", "Treino 4x por semana", 44.90, 38.50],
                ["T5", "Treino 5x por semana", 49.90, 43.50],
                ["T6", "Treino 6x por semana", 54.90, 48.50]
            ];
            ?>

            <?php foreach ($treinos as $treino): ?>
                <?php
                $codigo = $treino[0];
                $nome = $treino[1];
                $normal = valorPreco($precosAtuais, $codigo, "preco_normal", $treino[2]);
                $fundador = valorPreco($precosAtuais, $codigo, "preco_fundador", $treino[3]);
                ?>

                <tr>
                    <td><?php echo e($nome); ?></td>

                    <td>
                        <input 
                            type="number" 
                            step="0.01" 
                            name="precos[<?php echo $codigo; ?>][normal]" 
                            value="<?php echo inputValor($normal); ?>"
                            form="formPrecos"
                        >
                    </td>

                    <td>
                        <input 
                            type="number" 
                            step="0.01" 
                            name="precos[<?php echo $codigo; ?>][fundador]" 
                            value="<?php echo inputValor($fundador); ?>"
                            form="formPrecos"
                        >
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php mostrarServicosAdicionados($mysql, "TREINOS", true); ?>

    <form method="POST" class="adicionar-servico-box">
        <input type="hidden" name="categoria_servico" value="TREINOS">

        <input type="text" name="nome_servico" placeholder="+ Adicionar serviço aos treinos" required>
        <input type="number" step="0.01" name="preco_servico" placeholder="Preço normal" required>
        <input type="number" step="0.01" name="preco_fundador_servico" placeholder="Preço fundador" required>

        <button type="submit" name="adicionar_servico">Adicionar</button>
    </form>

    <h2>Extras mensais</h2>

    <table class="tabela-precos">
        <thead>
            <tr>
                <th>Extra</th>
                <th>Acréscimo mensal</th>
            </tr>
        </thead>

        <tbody>
            <tr>
                <td>Pilates/Dança</td>
                <td>
                    <input 
                        type="number" 
                        step="0.01" 
                        name="precos[EXTRA][normal]" 
                        value="<?php echo inputValor(valorPreco($precosAtuais, 'EXTRA', 'preco_normal', 2.00)); ?>"
                        form="formPrecos"
                    >
                </td>
            </tr>

            <tr>
                <td>Plano de Treino</td>
                <td>
                    <input 
                        type="number" 
                        step="0.01" 
                        name="precos[EXTRA_PT][normal]" 
                        value="<?php echo inputValor(valorPreco($precosAtuais, 'EXTRA_PT', 'preco_normal', 5.00)); ?>"
                        form="formPrecos"
                    >
                </td>
            </tr>
        </tbody>
    </table>

    <div class="nota-precos">
        Estes valores são somados ao preço mensal do cliente quando a opção estiver ativa na página de clientes.
    </div>

    <h2>Personal Trainer</h2>
    <h3>Preços mensais</h3>

    <table class="tabela-precos">
        <thead>
            <tr>
                <th>Serviço</th>
                <th>Preço</th>
                <th>Observação</th>
            </tr>
        </thead>

        <tbody>
            <?php
            $pts = [
                ["PTD", "PT Duo", 105.00, "Treino acompanhado em dupla"],
                ["PT2", "PT 2x por semana", 140.00, "Personal trainer duas vezes por semana"],
                ["PT3", "PT 3x por semana", 170.00, "Personal trainer três vezes por semana"]
            ];
            ?>

            <?php foreach ($pts as $pt): ?>
                <?php
                $codigo = $pt[0];
                $nome = $pt[1];
                $preco = valorPreco($precosAtuais, $codigo, "preco_normal", $pt[2]);
                ?>

                <tr>
                    <td><?php echo e($nome); ?></td>

                    <td>
                        <input 
                            type="number" 
                            step="0.01" 
                            name="precos[<?php echo $codigo; ?>][normal]" 
                            value="<?php echo inputValor($preco); ?>"
                            form="formPrecos"
                        >
                    </td>

                    <td><?php echo e($pt[3]); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php mostrarServicosAdicionados($mysql, "PT", false); ?>

    <form method="POST" class="adicionar-servico-box">
        <input type="hidden" name="categoria_servico" value="PT">

        <input type="text" name="nome_servico" placeholder="+ Adicionar serviço PT" required>
        <input type="number" step="0.01" name="preco_servico" placeholder="Preço" required>

        <button type="submit" name="adicionar_servico">Adicionar</button>
    </form>

    <h2>Outros valores</h2>

    <div class="precos-grid">
        <div class="preco-card">
            <h3>Seguro</h3>
            <p>Renovação anual.</p>

            <input 
                type="number" 
                step="0.01" 
                name="precos[S][normal]" 
                value="<?php echo inputValor(valorPreco($precosAtuais, 'S', 'preco_normal', 20.00)); ?>"
                form="formPrecos"
            >
        </div>

        <div class="preco-card">
            <h3>Sem frequência semanal</h3>

            <div class="linha-preco">
                <span>Treino em grupo</span>
                <input 
                    type="number" 
                    step="0.01" 
                    name="precos[AV_TG][normal]" 
                    value="<?php echo inputValor(valorPreco($precosAtuais, 'AV_TG', 'preco_normal', 7.50)); ?>"
                    form="formPrecos"
                >
            </div>

            <div class="linha-preco">
                <span>Aulas especiais</span>
                <input 
                    type="number" 
                    step="0.01" 
                    name="precos[AV_AE][normal]" 
                    value="<?php echo inputValor(valorPreco($precosAtuais, 'AV_AE', 'preco_normal', 10.00)); ?>"
                    form="formPrecos"
                >
            </div>

            <?php mostrarServicosAdicionados($mysql, "AVULSOS", false); ?>

            <form method="POST" class="adicionar-servico-box pequeno">
                <input type="hidden" name="categoria_servico" value="AVULSOS">

                <input type="text" name="nome_servico" placeholder="+ Serviço avulso" required>
                <input type="number" step="0.01" name="preco_servico" placeholder="Preço" required>

                <button type="submit" name="adicionar_servico">Adicionar</button>
            </form>
        </div>

        <div class="preco-card">
            <h3>Consumíveis</h3>

            <div class="linha-preco">
                <span>Café</span>
                <input 
                    type="number" 
                    step="0.01" 
                    name="precos[CAF][normal]" 
                    value="<?php echo inputValor(valorPreco($precosAtuais, 'CAF', 'preco_normal', 0.60)); ?>"
                    form="formPrecos"
                >
            </div>

            <div class="linha-preco">
                <span>Água 0,5L</span>
                <input 
                    type="number" 
                    step="0.01" 
                    name="precos[AG05][normal]" 
                    value="<?php echo inputValor(valorPreco($precosAtuais, 'AG05', 'preco_normal', 0.70)); ?>"
                    form="formPrecos"
                >
            </div>

            <div class="linha-preco">
                <span>Água 1,5L</span>
                <input 
                    type="number" 
                    step="0.01" 
                    name="precos[AG15][normal]" 
                    value="<?php echo inputValor(valorPreco($precosAtuais, 'AG15', 'preco_normal', 1.20)); ?>"
                    form="formPrecos"
                >
            </div>

            <?php mostrarServicosAdicionados($mysql, "CONSUMIVEIS", false); ?>

            <form method="POST" class="adicionar-servico-box pequeno">
                <input type="hidden" name="categoria_servico" value="CONSUMIVEIS">

                <input type="text" name="nome_servico" placeholder="+ Consumível" required>
                <input type="number" step="0.01" name="preco_servico" placeholder="Preço" required>

                <button type="submit" name="adicionar_servico">Adicionar</button>
            </form>
        </div>
    </div>

    <h2>Outros serviços</h2>

    <?php mostrarServicosAdicionados($mysql, "OUTROS", false); ?>

    <form method="POST" class="adicionar-servico-box">
        <input type="hidden" name="categoria_servico" value="OUTROS">

        <input type="text" name="nome_servico" placeholder="+ Adicionar outro serviço" required>
        <input type="number" step="0.01" name="preco_servico" placeholder="Preço" required>

        <button type="submit" name="adicionar_servico">Adicionar</button>
    </form>

    <div class="guardar-todos-area" style="margin-top: 25px;">
        <button type="submit" name="atualizar_precos" class="btn-guardar-todos" form="formPrecos">
            Atualizar valores
        </button>
    </div>

    <p class="valores-iva">
        Valores com IVA incluído à taxa legal em vigor.
    </p>
</section>

</main>
</body>
</html>
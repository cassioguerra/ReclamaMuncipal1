<?php

/** @var yii\web\View $this */
/** @var array $old valores digitados antes de um erro (para não perder o texto) */
/** @var app\models\Reclamacao|null $editando reclamação em edição (modo editar) */
/** @var app\models\ReclamacaoFoto[]|null $fotosExistentes fotos já salvas (modo editar) */
/** @var string|null $copiadaDe protocolo da reclamação copiada ("Registrar de novo") */

use yii\bootstrap5\Html;
use yii\helpers\Url;

$editando        = $editando ?? null;
$fotosExistentes = $fotosExistentes ?? [];
$copiadaDe       = $copiadaDe ?? null;
$this->title = $editando ? 'Editar Reclamação' : 'Registrar Reclamação';
$this->params['breadcrumbs'][] = $this->title;

$usuario = Yii::$app->user->identity;
$old = isset($old) && is_array($old) ? $old : [];
$v = static fn(string $k): string => isset($old[$k]) && is_scalar($old[$k]) ? (string) $old[$k] : '';
?>

        <?php if ($editando): ?>
        <div class="alert alert-warning">
            <i class="bi bi-pencil-square me-1"></i>
            Editando a reclamação <strong><?= Html::encode((string) ($editando->protocolo ?: ('#' . $editando->id))) ?></strong>.
            Ao salvar, a data de abertura passa a ser agora (a original fica no histórico) e o protocolo continua o mesmo.
            A edição só é possível enquanto a reclamação estiver Pendente.
        </div>
        <?php elseif ($copiadaDe): ?>
        <div class="alert alert-info">
            <i class="bi bi-files me-1"></i>
            Dados copiados da reclamação <strong><?= Html::encode($copiadaDe) ?></strong>; confira antes de enviar.
            As fotos não são copiadas e um novo protocolo será gerado.
        </div>
        <?php endif ?>

        <!-- Banner do usuário logado -->
        <div class="usuario-banner mb-4">
            <div class="avatar-circle">
                <?= Html::encode(mb_strtoupper(mb_substr($usuario->username, 0, 1, 'UTF-8'), 'UTF-8')) ?>
            </div>
            <div>
                <p class="mb-0 fw-bold text-verde-escuro">
                    Reclamando como: <span class="text-verde"><?= Html::encode($usuario->username) ?></span>
                </p>
                <p class="mb-0 text-muted small">
                    <i class="bi bi-bell-fill me-1"></i>Você receberá atualizações sobre o andamento desta reclamação
                </p>
            </div>
        </div>

        <div class="row g-5">
            <div class="col-lg-8">
                <div class="form-card">
                    <h3 class="form-card-titulo">
                        <i class="bi bi-clipboard-text text-verde"></i> Dados da Reclamação
                    </h3>

                    <form id="form-reclamacao"
                          method="post"
                          action="<?= $editando ? Url::to(['/site/editar', 'id' => $editando->id]) : Url::to(['/site/reclamar']) ?>"
                          enctype="multipart/form-data" class="mt-3">
                        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->csrfToken) ?>
                        <?php if ($copiadaDe && !$editando && $v('copiar') !== ''): ?>
                        <?= Html::hiddenInput('copiar', $v('copiar')) ?>
                        <?php endif ?>

                        <!-- Categoria -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-grid me-1"></i>Categoria do Problema
                            </label>
                            <div class="categoria-grid">
                                <?php
                                $cats = [
                                    ['val' => 'infraestrutura', 'bi' => 'bi-cone-striped',     'label' => 'Infraestrutura'],
                                    ['val' => 'saneamento',     'bi' => 'bi-droplet-fill',      'label' => 'Saneamento'],
                                    ['val' => 'saude',          'bi' => 'bi-heart-pulse-fill',  'label' => 'Saúde'],
                                    ['val' => 'educacao',       'bi' => 'bi-mortarboard-fill',  'label' => 'Educação'],
                                    ['val' => 'transporte',     'bi' => 'bi-bus-front-fill',    'label' => 'Transporte'],
                                    ['val' => 'seguranca',      'bi' => 'bi-shield-fill-check', 'label' => 'Segurança'],
                                    ['val' => 'meio-ambiente',  'bi' => 'bi-tree-fill',         'label' => 'Meio Ambiente'],
                                    ['val' => 'outros',         'bi' => 'bi-list-check',        'label' => 'Outros'],
                                ];
                                foreach ($cats as $i => $c):
                                ?>
                                <label class="cat-opcao">
                                    <input type="radio" name="categoria" value="<?= Html::encode($c['val']) ?>" <?= $i === 0 ? 'required' : '' ?> <?= $v('categoria') === $c['val'] ? 'checked' : '' ?>>
                                    <span class="cat-opcao-inner cat-<?= Html::encode($c['val']) ?>">
                                        <i class="bi <?= Html::encode($c['bi']) ?> cat-opcao-icone-bi"></i>
                                        <span class="cat-opcao-label"><?= Html::encode($c['label']) ?></span>
                                    </span>
                                </label>
                                <?php endforeach ?>
                            </div>
                        </div>

                        <!-- Título -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="titulo">
                                <i class="bi bi-pencil me-1"></i>Título da Reclamação
                            </label>
                            <input type="text" id="titulo" name="titulo" class="form-control form-control-lg"
                                   placeholder="Resumo breve do problema (ex.: Buraco na Rua das Flores)"
                                   maxlength="200" required value="<?= Html::encode($v('titulo')) ?>">
                            <div class="form-text text-end"><span data-contador="titulo">0</span>/200</div>
                        </div>

                        <!-- Descrição -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="descricao">
                                <i class="bi bi-chat-text me-1"></i>Descrição Detalhada
                            </label>
                            <textarea id="descricao" name="descricao" class="form-control" rows="5"
                                      placeholder="Descreva o problema com detalhes: o que aconteceu, desde quando, quantas pessoas são afetadas..."
                                      maxlength="2000"><?= Html::encode($v('descricao')) ?></textarea>
                            <div class="form-text text-end"><span data-contador="descricao">0</span>/2000</div>
                        </div>

                        <!-- Localização: CEP -> cidade/UF/bairro/rua automáticos (ViaCEP) -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="cep">
                                <i class="bi bi-geo-alt me-1"></i>CEP do local do problema
                            </label>
                            <div class="row g-2">
                                <div class="col-sm-5">
                                    <input type="text" id="cep" name="cep" class="form-control form-control-lg"
                                           inputmode="numeric" autocomplete="postal-code" maxlength="14" required
                                           placeholder="00000-000" value="<?= Html::encode($v('cep')) ?>">
                                </div>
                                <div class="col-sm-7 d-flex align-items-center">
                                    <span id="cep-status" class="small text-muted" role="status" aria-live="polite">
                                        Digite o CEP para preencher a cidade automaticamente.
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="row mb-4">
                            <div class="col-8">
                                <label class="form-label fw-semibold" for="cidade"><i class="bi bi-buildings me-1"></i>Cidade</label>
                                <input type="text" id="cidade" name="cidade" class="form-control form-control-lg"
                                       maxlength="100" required readonly placeholder="Vem do CEP" value="<?= Html::encode($v('cidade')) ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label fw-semibold" for="uf">UF</label>
                                <input type="text" id="uf" name="uf" class="form-control form-control-lg" maxlength="2" required readonly
                                       placeholder="UF" value="<?= Html::encode(strtoupper($v('uf'))) ?>">
                            </div>
                        </div>
                        <div class="row mb-4">
                            <div class="col-md-8">
                                <label class="form-label fw-semibold" for="endereco">
                                    <i class="bi bi-signpost me-1"></i>Rua, número e ponto de referência
                                </label>
                                <input type="text" id="endereco" name="endereco" class="form-control form-control-lg"
                                       placeholder="Ex.: Rua das Flores, 120, próximo à praça" maxlength="300" value="<?= Html::encode($v('endereco')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold" for="bairro">
                                    <i class="bi bi-map me-1"></i>Bairro
                                </label>
                                <input type="text" id="bairro" name="bairro" class="form-control form-control-lg"
                                       placeholder="Bairro" maxlength="100" value="<?= Html::encode($v('bairro')) ?>">
                            </div>
                        </div>

                        <!-- Urgência -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-exclamation-triangle me-1"></i>Nível de Urgência
                            </label>
                            <div class="urgencia-opcoes">
                                <label class="urgencia-opcao urgencia-baixa">
                                    <input type="radio" name="urgencia" value="baixa" <?= in_array($v('urgencia'), ['', 'baixa'], true) ? 'checked' : '' ?>>
                                    <span class="urgencia-inner">
                                        <i class="bi bi-arrow-down-circle-fill"></i> Baixa
                                    </span>
                                </label>
                                <label class="urgencia-opcao urgencia-media">
                                    <input type="radio" name="urgencia" value="media" <?= $v('urgencia') === 'media' ? 'checked' : '' ?>>
                                    <span class="urgencia-inner">
                                        <i class="bi bi-dash-circle-fill"></i> Média
                                    </span>
                                </label>
                                <label class="urgencia-opcao urgencia-alta">
                                    <input type="radio" name="urgencia" value="alta" <?= $v('urgencia') === 'alta' ? 'checked' : '' ?>>
                                    <span class="urgencia-inner">
                                        <i class="bi bi-exclamation-circle-fill"></i> Alta
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Upload de Fotos -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-images me-1"></i>Fotos do Problema
                                <span class="text-muted fw-normal"> — opcional, até 5 imagens<?= $fotosExistentes ? ' no total' : '' ?></span>
                            </label>
                            <?php if ($fotosExistentes): ?>
                            <div class="mb-2">
                                <p class="small text-muted mb-1">Fotos atuais — marque para remover ao salvar:</p>
                                <div class="d-flex flex-wrap gap-3">
                                    <?php foreach ($fotosExistentes as $f): ?>
                                    <label class="text-center small">
                                        <img src="<?= Html::encode(Yii::getAlias('@web') . '/uploads/reclamacoes/' . basename((string) $f->caminho)) ?>"
                                             alt="Foto atual" style="width:80px;height:80px;object-fit:cover;border-radius:8px;border:2px solid #e2e8f0;display:block;">
                                        <input type="checkbox" class="foto-remover" name="remover_fotos[]" value="<?= (int) $f->id ?>"> Remover
                                    </label>
                                    <?php endforeach ?>
                                </div>
                            </div>
                            <?php endif ?>
                            <div class="upload-area" id="upload-area" role="button" tabindex="0"
                                 aria-label="Clique ou arraste fotos aqui">
                                <i class="bi bi-cloud-arrow-up upload-icone"></i>
                                <p class="upload-texto">
                                    Arraste as fotos aqui ou
                                    <span class="upload-link">clique para selecionar</span>
                                </p>
                                <p class="upload-dica">JPG, PNG ou WEBP &bull; Máx. 10 MB cada &bull; Até 5 fotos</p>
                                <input type="file" id="fotos" name="fotos[]"
                                       accept="image/jpeg,image/png,image/webp"
                                       multiple class="upload-input" aria-hidden="true">
                            </div>
                            <div id="preview-fotos" class="preview-fotos"></div>
                        </div>

                        <!-- Botões -->
                        <div class="d-flex gap-3 mt-4">
                            <?= Html::a(
                                '<i class="bi bi-arrow-left me-2"></i>Cancelar',
                                $editando ? Url::to(['/site/detalhe', 'id' => $editando->id]) : Url::to(['/site/index']),
                                ['class' => 'btn btn-verde-outline']
                            ) ?>
                            <button type="submit" class="btn btn-verde-principal flex-grow-1">
                                <i class="bi bi-send-fill me-2"></i><?= $editando ? 'Salvar alterações' : 'Enviar Reclamação' ?>
                            </button>
                        </div>

                    </form>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="col-lg-4">
                <div class="info-card">
                    <h4 class="info-card-titulo">
                        <i class="bi bi-info-circle-fill text-verde me-2"></i>Como funciona?
                    </h4>
                    <ol class="info-passos">
                        <li>
                            <strong>Preencha o formulário</strong><br>
                            <span class="text-muted small">Informe o local e descreva o problema com detalhes</span>
                        </li>
                        <li>
                            <strong>Adicione fotos</strong><br>
                            <span class="text-muted small">Imagens ajudam a identificar o problema mais rapidamente</span>
                        </li>
                        <li>
                            <strong>Envie a reclamação</strong><br>
                            <span class="text-muted small">Sua solicitação é protocolada automaticamente</span>
                        </li>
                        <li>
                            <strong>Acompanhe o status</strong><br>
                            <span class="text-muted small">Receba atualizações sobre o andamento</span>
                        </li>
                    </ol>
                </div>
                <div class="info-card mt-3">
                    <h4 class="info-card-titulo">
                        <i class="bi bi-clock-fill text-verde me-2"></i>Prazo de Resposta
                    </h4>
                    <p class="text-muted small mb-0">
                        Reclamações são respondidas em até
                        <strong class="text-verde">72 horas</strong> úteis após o protocolo.
                    </p>
                </div>
                <div class="info-card mt-3">
                    <h4 class="info-card-titulo">
                        <i class="bi bi-person-check-fill text-verde me-2"></i>Usuário Identificado
                    </h4>
                    <p class="text-muted small mb-2">
                        Esta reclamação será vinculada à sua conta, facilitando o acompanhamento.
                    </p>
                    <?= Html::a(
                        '<i class="bi bi-person me-1"></i>Ver Meu Perfil',
                        Url::to(['/site/perfil']),
                        ['class' => 'btn btn-verde-outline w-100 btn-sm']
                    ) ?>
                </div>
            </div>
        </div>

<?php $this->registerJs("(function () {
    // ── Upload preview ───────────────────────────────────────────────────
    var area  = document.getElementById('upload-area');
    var input = document.getElementById('fotos');
    var prev  = document.getElementById('preview-fotos');

    area.addEventListener('click', function () { input.click(); });
    area.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') input.click(); });

    var MAX_FOTO = 10 * 1024 * 1024;
    function criarPreviews(files) {
        prev.innerHTML = '';
        var lista = Array.from(files);
        var grandes = lista.filter(function (f) { return f.size > MAX_FOTO; });
        if (grandes.length) {
            alert('Fotos maiores que 10 MB não serão enviadas: ' + grandes.map(function (f) { return f.name; }).join(', '));
        }
        var maxNovas = Math.max(0, 5 - document.querySelectorAll('.foto-remover:not(:checked)').length);
        if (lista.length > maxNovas) {
            alert('Limite de 5 fotos no total: só as primeiras ' + maxNovas + ' serão enviadas.');
        }
        var validas = lista.filter(function (f) { return f.size <= MAX_FOTO; }).slice(0, maxNovas);
        try {
            // O que não vale não é enviado: evita um envio enorme recusado pelo servidor.
            var dt = new DataTransfer();
            validas.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
        } catch (e) { /* navegador antigo: o servidor também confere */ }
        validas.forEach(function (file) {
            if (!file.type.startsWith('image/')) return;
            var reader = new FileReader();
            reader.onload = function (e) {
                var item = document.createElement('div');
                item.className = 'preview-item';
                var img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'preview-img';
                img.alt = file.name;
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'preview-remove';
                btn.title = 'Remover foto';
                btn.innerHTML = '<i class=\"bi bi-x-circle-fill\"></i>';
                btn.addEventListener('click', function () { item.remove(); });
                item.appendChild(img);
                item.appendChild(btn);
                prev.appendChild(item);
            };
            reader.readAsDataURL(file);
        });
    }

    input.addEventListener('change', function () { criarPreviews(this.files); });
    area.addEventListener('dragover',  function (e) { e.preventDefault(); area.classList.add('drag-over'); });
    area.addEventListener('dragleave', function ()  { area.classList.remove('drag-over'); });
    area.addEventListener('drop', function (e) {
        e.preventDefault();
        area.classList.remove('drag-over');
        criarPreviews(e.dataTransfer.files);
    });

    // ── Prevenção de dupla submissão ────────────────────────────────────
    var form      = document.getElementById('form-reclamacao');
    var submitBtn = form.querySelector('button[type=\"submit\"]');
    form.addEventListener('submit', function () {
        if (submitBtn.disabled) { return; }
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class=\"spinner-border spinner-border-sm me-2\" role=\"status\" aria-hidden=\"true\"></span>Enviando...';
    });
}());
"); ?>

<script>
(function () {
    // Contador de caracteres (conta como o servidor: por caractere, não por byte).
    document.querySelectorAll('[data-contador]').forEach(function (el) {
        var campo = document.getElementById(el.getAttribute('data-contador'));
        if (!campo) { return; }
        function atualiza() { el.textContent = Array.from(campo.value).length; }
        campo.addEventListener('input', atualiza);
        atualiza();
    });
})();
</script>

<script>
(function () {
    // Busca automática de endereço pelo CEP (ViaCEP, gratuita). Tudo continua editável:
    // se a busca falhar ou o CEP não existir, a pessoa preenche cidade e UF à mão.
    var cep = document.getElementById('cep'), cidade = document.getElementById('cidade'),
        uf = document.getElementById('uf'), bairro = document.getElementById('bairro'),
        rua = document.getElementById('endereco'), status = document.getElementById('cep-status');
    var ultimo = '', ctrl = null;

    function travar(sim) { cidade.readOnly = sim; uf.readOnly = sim; }
    function msg(texto, cor) { status.textContent = texto; status.className = 'small ' + (cor || 'text-muted'); }

    function formata() {
        var d = cep.value.replace(/\D/g, '').slice(0, 8);
        cep.value = d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d;
        return d;
    }

    var preenchidoAuto = {};   // campos que o CEP preencheu (só esses podem ser sobrescritos)
    function auto(el, valor) {
        if (!el.value.trim() || preenchidoAuto[el.id]) { el.value = valor; preenchidoAuto[el.id] = true; }
    }
    ['bairro', 'endereco'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () { preenchidoAuto[id] = false; });
        document.getElementById(id).addEventListener('change', function () { preenchidoAuto[id] = false; });
    });

    function buscar(d) {
        if (ctrl) { ctrl.abort(); }
        var meu = ctrl = ('AbortController' in window) ? new AbortController() : null;
        var timer = setTimeout(function () { if (meu) { meu.abort(); } }, 7000);
        msg('Buscando CEP...', 'text-muted');
        fetch('https://viacep.com.br/ws/' + d + '/json/', meu ? { signal: meu.signal } : {})
            .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
            .then(function (j) {
                if (cep.value.replace(/\D/g, '') !== d) { return; }
                if (j.erro) {
                    ['bairro', 'endereco'].forEach(function (id) { if (preenchidoAuto[id]) { document.getElementById(id).value = ''; preenchidoAuto[id] = false; } });
                    cidade.value = ''; uf.value = ''; travar(true);
                    msg('CEP não encontrado. Confira o número digitado.', 'text-danger'); return; }
                if (j.localidade) { cidade.value = j.localidade; }
                if (j.uf) { uf.value = j.uf; }
                travar(true);
                if (j.bairro) { auto(bairro, j.bairro); }
                var rodouRua = false;
                if (j.logradouro && (!rua.value.trim() || preenchidoAuto.endereco)) {
                    rua.value = j.logradouro + ', '; preenchidoAuto.endereco = true; rodouRua = true;
                }
                msg('Encontrado: ' + (j.localidade || '') + '/' + (j.uf || '') + '. Complete com o número.', 'text-success');
                if (rodouRua && document.activeElement === cep) { rua.focus(); }
            })
            .catch(function (e) {
                if (e && e.name === 'AbortError' && ctrl !== meu) { return; }   // substituída por busca mais nova
                if (cep.value.replace(/\D/g, '') !== d) { return; }
                travar(false); msg('Não foi possível buscar o CEP agora. Preencha cidade e UF manualmente.', 'text-warning');
            })
            .finally(function () { clearTimeout(timer); });
    }

    cep.addEventListener('input', function () {
        var d = formata();
        if (d.length === 8 && d !== ultimo) { ultimo = d; buscar(d); }
        else if (d.length < 8) { ultimo = ''; cidade.value = ''; uf.value = ''; travar(true); msg('Digite o CEP para preencher a cidade automaticamente.'); }
    });
    formata();
})();
</script>

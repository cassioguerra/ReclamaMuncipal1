<?php

namespace app\controllers;

use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\Response;
use yii\filters\VerbFilter;
use app\models\LoginForm;
use app\models\Cidadao;
use app\models\Reclamacao;
use app\models\Categoria;
use app\models\ReclamacaoFoto;
use app\models\ReclamacaoHistorico;
use app\models\ReclamacaoEvidencia;
use app\models\Blog;
use app\models\ReclamacaoComentario;
use app\models\ComentarioDenuncia;
use app\models\AlterarSenhaForm;
use app\models\RedefinirSenhaForm;
use app\components\Throttle;
use app\components\Mailer;
use yii\helpers\Html;

class SiteController extends Controller
{
    /**
     * {@inheritdoc}
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout', 'reclamar', 'editar', 'perfil', 'dashboard', 'alterar-senha', 'comentar', 'comentario-apagar', 'comentario-denunciar'],
                'rules' => [
                    [
                        'actions' => ['logout', 'reclamar', 'editar', 'perfil', 'dashboard', 'alterar-senha', 'comentar', 'comentario-apagar', 'comentario-denunciar'],
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'],
                    'comentar' => ['post'],
                    'comentario-apagar' => ['post'],
                    'comentario-denunciar' => ['post'],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function actions()
    {
        return [
            'error' => [
                'class' => 'yii\web\ErrorAction',
            ],
            'captcha' => [
                'class' => 'yii\captcha\CaptchaAction',
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null,
            ],
        ];
    }

    /**
     * Páginas de erro (403/404...) usam o menu do perfil logado, para não perder o caminho ao painel.
     */
    public function beforeAction($action)
    {
        if ($action->id === 'error' && !Yii::$app->user->isGuest) {
            $this->layout = 'sidebar';
        }
        return parent::beforeAction($action);
    }

    /**
     * Displays homepage.
     *
     * @return string
     */
    public function actionIndex()
    {
        $this->layout = Yii::$app->user->isGuest ? 'main' : 'sidebar';

        $db = Yii::$app->db;

        $total = (int) $db->createCommand('SELECT COUNT(*) FROM reclamacao')->queryScalar();

        $resolvidas = (int) $db->createCommand(
            "SELECT COUNT(*) FROM reclamacao WHERE status_rec = 'resolvida'"
        )->queryScalar();

        $pctResolvidas = $total > 0 ? round(($resolvidas / $total) * 100) : 0;

        $tempoMedioHoras = null;
        if ($resolvidas > 0) {
            $raw = $db->createCommand(
                "SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at))
                   FROM reclamacao WHERE status_rec = 'resolvida'"
            )->queryScalar();
            if ($raw !== null && $raw !== false) {
                $tempoMedioHoras = (int) round((float) $raw);
            }
        }

        $totalCategorias = (int) $db->createCommand(
            'SELECT COUNT(*) FROM categoria WHERE ativo = 1'
        )->queryScalar();

        // Posts recentes do blog para o carrossel (até 6)
        $blogPosts = [];
        try {
            $blogPosts = Blog::find()
                ->where(['ativo' => 1])
                ->orderBy(['id' => SORT_DESC])
                ->limit(6)
                ->all();
        } catch (\Exception $e) {
            // Tabela BLOG ainda não existe (migration pendente)
        }

        return $this->render('index', [
            'statTotal'          => $total,
            'statPctResolvidas'  => (int) $pctResolvidas,
            'statTempoMedio'     => $tempoMedioHoras,
            'statCategorias'     => $totalCategorias,
            'blogPosts'          => $blogPosts,
        ]);
    }

    /**
     * Login action.
     *
     * @return Response|string
     */
    public function actionLogin()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->redirect($this->destinoPosLogin());
        }

        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            return $this->redirect($this->destinoPosLogin());
        }

        $model->password = '';
        return $this->render('login', [
            'model' => $model,
        ]);
    }

    /**
     * Destino após o login: volta para a página que o usuário tentou acessar
     * (returnUrl); sem ela, gestor vai ao painel e cidadão ao dashboard.
     */
    private function destinoPosLogin()
    {
        $padrao = Yii::$app->user->identity->isGestor() ? ['/gestao/index'] : ['/site/dashboard'];
        return Yii::$app->user->getReturnUrl($padrao);
    }

    /**
     * Logout action.
     *
     * @return Response
     */
    public function actionLogout()
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Registrar reclamação.
     *
     * @return string
     */
    public function actionReclamar()
    {
        $this->layout = 'sidebar';

        if (Yii::$app->request->isPost) {
            $post = Yii::$app->request->post();

            $post = $this->normalizarPostReclamacao($post);
            $model = new Reclamacao();
            $model->cidadao_id = Yii::$app->user->id;
            $model->status_rec = Reclamacao::STATUS_PENDENTE;
            $erroCep = $this->aplicarPostNaReclamacao($model, $post);
            $copiadaDe = $this->protocoloCopiado($post['copiar'] ?? null);
            if ($erroCep !== null) {
                Yii::$app->session->setFlash('error', $erroCep);
                return $this->render('reclamar', ['old' => $post, 'copiadaDe' => $copiadaDe]);
            }

            $salvou = false;
            $transacao = Yii::$app->db->beginTransaction();
            try {
                $salvou = $model->save();
                $salvou ? $transacao->commit() : $transacao->rollBack();
            } catch (\app\components\DadosInvalidosException $e) {
                $transacao->rollBack();
                Yii::$app->session->setFlash('error', $e->getMessage());
                return $this->render('reclamar', ['old' => $post, 'copiadaDe' => $copiadaDe]);
            } catch (\yii\db\Exception $e) {
                $transacao->rollBack();
                Yii::error('Falha ao salvar reclamação: ' . $e->getMessage(), 'reclamar');
                Yii::$app->session->setFlash('error', 'Não foi possível registrar a reclamação agora. Seus dados foram mantidos; tente enviar novamente.');
                return $this->render('reclamar', ['old' => $post, 'copiadaDe' => $copiadaDe]);
            } finally {
                if ($transacao->getIsActive()) {
                    $transacao->rollBack();
                }
            }

            if ($salvou) {
                $model->refresh();
                $avisosFotos = $this->salvarFotos($model);
                if ($avisosFotos) {
                    Yii::$app->session->setFlash('warning', 'Reclamação registrada, mas: ' . implode(' ', $avisosFotos));
                }

                $protocolo = $model->protocolo ?: ('#' . $model->id);
                Yii::$app->session->setFlash(
                    'success',
                    'Reclamação registrada com sucesso! Protocolo: ' . Html::encode((string) $protocolo)
                );
                return $this->redirect(['/site/detalhe', 'id' => $model->id]);
            }

            // Erros de validação
            $erros = [];
            foreach ($model->getErrors() as $msgs) {
                $erros[] = $msgs[0];
            }
            Yii::$app->session->setFlash('error', implode(' ', $erros));
            return $this->render('reclamar', ['old' => $post, 'copiadaDe' => $copiadaDe]);
        }

        // "Registrar de novo": pré-preenche com os dados de uma reclamação do próprio autor (sem fotos/protocolo/status).
        $copiadaDe = null;
        $old = [];
        $copiarId = Yii::$app->request->get('copiar');
        if ($copiarId !== null) {
            $orig = $this->carregarParaCopia($copiarId);
            $old = [
                'categoria' => $orig->categoria ? (string) $orig->categoria->slug : '',
                'titulo' => (string) $orig->titulo, 'descricao' => (string) $orig->descricao,
                'urgencia' => (string) $orig->urgencia, 'cep' => (string) $orig->cep,
                'cidade' => (string) $orig->cidade, 'uf' => (string) $orig->uf,
                'bairro' => (string) $orig->bairro, 'endereco' => (string) $orig->endereco,
                'copiar' => (string) $orig->id,
            ];
            $copiadaDe = (string) ($orig->protocolo ?: ('#' . $orig->id));
        }
        return $this->render('reclamar', ['old' => $old, 'copiadaDe' => $copiadaDe]);
    }

    /** Só texto: valor que não é string (ex.: array no POST) vira vazio; quebra de linha vira \n (conta 1, como no model). */
    private function normalizarPostReclamacao(array $post): array
    {
        foreach (['categoria', 'titulo', 'descricao', 'endereco', 'bairro', 'cep', 'cidade', 'uf', 'urgencia', 'copiar'] as $campo) {
            $v = $post[$campo] ?? '';
            $post[$campo] = is_string($v) ? str_replace(["\r\n", "\r"], "\n", $v) : '';
        }
        return $post;
    }

    /**
     * Regras de criação/edição: categoria, textos, urgência e CEP (cidade/UF vêm do ViaCEP no servidor).
     * A validação do model é feita por quem chama. Devolve mensagem de erro (CEP inexistente) ou null.
     */
    private function aplicarPostNaReclamacao(Reclamacao $model, array $post): ?string
    {
        $categoria = Categoria::find()->where(['slug' => $post['categoria'], 'ativo' => 1])->one();
        $model->categoria_id = $categoria ? $categoria->id : null;
        $model->titulo       = $post['titulo'];
        $model->descricao    = $post['descricao'];
        $model->endereco     = $post['endereco'];
        $model->bairro       = $post['bairro'];
        $model->cep          = $post['cep'];
        $model->cidade       = $post['cidade'];
        $model->uf           = $post['uf'];
        $model->urgencia     = in_array($post['urgencia'], [
            Reclamacao::URGENCIA_BAIXA,
            Reclamacao::URGENCIA_MEDIA,
            Reclamacao::URGENCIA_ALTA,
        ], true) ? $post['urgencia'] : Reclamacao::URGENCIA_BAIXA;

        // Cidade e UF vêm do CEP (consulta no servidor): o que o navegador enviou é sobrescrito.
        // Se o ViaCEP estiver fora do ar, vale o que foi digitado (validado pelo model).
        $cepLimpo = preg_replace('/[\s.\-]/', '', (string) $model->cep);
        if (preg_match('/^\d{8}$/', $cepLimpo)) {
            $viaCep = \app\components\ViaCep::consultar($cepLimpo);
            if ($viaCep === false) {
                return 'CEP não encontrado. Confira o número digitado.';
            }
            if (is_array($viaCep)) {
                $model->cidade = $viaCep['cidade'];
                $model->uf     = $viaCep['uf'];
                if (trim((string) $model->bairro) === '' && $viaCep['bairro'] !== '') {
                    $model->bairro = mb_substr($viaCep['bairro'], 0, 100, 'UTF-8');
                }
            }
        }
        return null;
    }

    /** Reclamação de origem de "Registrar de novo": só o próprio autor. 404 se não existe; 403 se é de outro. */
    private function carregarParaCopia($id): Reclamacao
    {
        $rec = is_string($id) && ctype_digit($id) ? Reclamacao::find()->with('categoria')->where(['id' => (int) $id])->one() : null;
        if ($rec === null) {
            throw new \yii\web\NotFoundHttpException('Reclamação não encontrada.');
        }
        if ((int) $rec->cidadao_id !== (int) Yii::$app->user->id) {
            throw new \yii\web\ForbiddenHttpException('Você só pode copiar reclamações registradas por você.');
        }
        return $rec;
    }

    /** Protocolo da original só para o aviso "Dados copiados da reclamação X"; null se inválida/de outro. */
    private function protocoloCopiado($id): ?string
    {
        if (!is_string($id) || !ctype_digit($id)) {
            return null;
        }
        $rec = Reclamacao::find()->where(['id' => (int) $id, 'cidadao_id' => (int) Yii::$app->user->id])->one();
        return $rec ? (string) ($rec->protocolo ?: ('#' . $rec->id)) : null;
    }

    /**
     * Editar reclamação (só o autor, só enquanto Pendente). GET mostra o formulário; POST salva.
     * A data de abertura passa a ser agora, o protocolo não muda e o histórico guarda a abertura anterior.
     */
    public function actionEditar(int $id)
    {
        $this->layout = 'sidebar';
        $uid = (int) Yii::$app->user->id;

        $rec = Reclamacao::find()->with(['categoria', 'fotos'])->where(['id' => $id])->one();
        if ($rec === null) {
            throw new \yii\web\NotFoundHttpException('Reclamação não encontrada.');
        }
        if ((int) $rec->cidadao_id !== $uid) {
            throw new \yii\web\ForbiddenHttpException('Você só pode editar reclamações registradas por você.');
        }
        $msgStatus = 'Esta reclamação não está mais pendente e não pode ser editada. Use "Registrar de novo" se o problema continua.';
        if ($rec->status_rec !== Reclamacao::STATUS_PENDENTE) {
            Yii::$app->session->setFlash('error', $msgStatus);
            return $this->redirect(['/site/detalhe', 'id' => $rec->id]);
        }

        $fotos = $rec->fotos;
        $old = [
            'categoria' => $rec->categoria ? (string) $rec->categoria->slug : '',
            'titulo' => (string) $rec->titulo, 'descricao' => (string) $rec->descricao,
            'urgencia' => (string) $rec->urgencia, 'cep' => (string) $rec->cep,
            'cidade' => (string) $rec->cidade, 'uf' => (string) $rec->uf,
            'bairro' => (string) $rec->bairro, 'endereco' => (string) $rec->endereco,
        ];
        $view = static fn(array $o, array $f) => ['old' => $o, 'editando' => $rec, 'fotosExistentes' => $f];

        if (!Yii::$app->request->isPost) {
            return $this->render('reclamar', $view($old, $fotos));
        }

        $post = $this->normalizarPostReclamacao(Yii::$app->request->post());
        // Fotos a remover: só ids que são desta reclamação.
        $bruto = Yii::$app->request->post('remover_fotos', []);
        $remover = [];
        foreach (is_array($bruto) ? $bruto : [] as $rid) {
            if (is_string($rid) && ctype_digit($rid) && strlen($rid) < 10) {
                $remover[] = (int) $rid;
            }
        }
        $fotosIds = array_map(static fn($f) => (int) $f->id, $fotos);
        $remover = array_values(array_intersect(array_unique($remover), $fotosIds));

        $erro = $this->aplicarPostNaReclamacao($rec, $post);
        if ($erro === null && !$rec->validate()) {
            $erros = [];
            foreach ($rec->getErrors() as $msgs) {
                $erros[] = $msgs[0];
            }
            $erro = implode(' ', $erros);
        }
        if ($erro !== null) {
            Yii::$app->session->setFlash('error', $erro);
            return $this->render('reclamar', $view($post, $fotos));
        }

        $aberturaAnterior = null;
        $limiteNovas = 0;
        $caminhosRemovidos = [];
        $recusa = null;
        $transacao = Yii::$app->db->beginTransaction();
        try {
            // Confere o status DENTRO da transação: o UPDATE só acontece se ainda for Pendente, do autor
            // e com a mesma data de abertura lida (barra também edição dupla simultânea). 0 linhas = recusa.
            $aberturaAnterior = Yii::$app->db->createCommand(
                'SELECT created_at FROM reclamacao WHERE id = :id AND cidadao_id = :u AND status_rec = :s',
                [':id' => $id, ':u' => $uid, ':s' => Reclamacao::STATUS_PENDENTE]
            )->queryScalar();
            $afetadas = 0;
            if ($aberturaAnterior !== false && $aberturaAnterior !== null) {
                $afetadas = Reclamacao::updateAll(
                    [
                        'categoria_id' => $rec->categoria_id, 'titulo' => $rec->titulo, 'descricao' => $rec->descricao,
                        'endereco' => $rec->endereco, 'bairro' => $rec->bairro, 'cep' => $rec->cep,
                        'cidade' => $rec->cidade, 'uf' => $rec->uf, 'urgencia' => $rec->urgencia,
                        'created_at' => new \yii\db\Expression('NOW()'),
                        'updated_at' => new \yii\db\Expression('NOW()'),
                    ],
                    ['id' => $id, 'cidadao_id' => $uid, 'status_rec' => Reclamacao::STATUS_PENDENTE, 'created_at' => $aberturaAnterior]
                );
            }
            if ($afetadas !== 1) {
                $transacao->rollBack();
                $recusa = 'Não foi possível salvar: o andamento desta reclamação mudou enquanto você editava (ou ela já foi editada em outra aba). Nada foi alterado.';
            } else {
                if ($remover) {
                    $caminhosRemovidos = ReclamacaoFoto::find()->select('caminho')
                        ->where(['reclamacao_id' => $id, 'id' => $remover])->column();
                    ReclamacaoFoto::deleteAll(['reclamacao_id' => $id, 'id' => $remover]);
                }
                $restantes = (int) ReclamacaoFoto::find()->where(['reclamacao_id' => $id])->count();
                $limiteNovas = max(0, 5 - $restantes);

                $ts = strtotime((string) $aberturaAnterior);
                $hist = new ReclamacaoHistorico();
                $hist->reclamacao_id   = $id;
                $hist->status_anterior = Reclamacao::STATUS_PENDENTE;
                $hist->status_novo     = Reclamacao::STATUS_PENDENTE;
                $hist->observacao      = ReclamacaoHistorico::OBS_EDITADA . ' Abertura original: '
                    . ($ts ? date('d/m/Y H:i', $ts) : (string) $aberturaAnterior);
                $hist->gestor          = null; // nunca expõe o nome do autor no histórico público
                $hist->save(false);
                $transacao->commit();
            }
        } catch (\app\components\DadosInvalidosException $e) {
            $transacao->rollBack();
            Yii::$app->session->setFlash('error', $e->getMessage());
            return $this->render('reclamar', $view($post, $fotos));
        } catch (\Throwable $e) {
            $transacao->rollBack();
            Yii::error('Falha ao editar reclamação: ' . $e->getMessage(), 'reclamar');
            Yii::$app->session->setFlash('error', 'Não foi possível salvar a edição agora. Seus dados foram mantidos; tente novamente.');
            return $this->render('reclamar', $view($post, $fotos));
        }

        if ($recusa !== null) {
            Yii::$app->session->setFlash('error', $recusa);
            return $this->redirect(['/site/detalhe', 'id' => $id]);
        }

        $dir = Yii::getAlias('@webroot') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reclamacoes' . DIRECTORY_SEPARATOR;
        foreach ($caminhosRemovidos as $c) {
            @unlink($dir . basename((string) $c));
        }
        $avisos = $limiteNovas > 0 ? $this->salvarFotos($rec, $limiteNovas)
            : (\yii\web\UploadedFile::getInstancesByName('fotos') ? ['limite de 5 fotos por reclamação.'] : []);
        if ($avisos) {
            Yii::$app->session->setFlash('warning', 'Reclamação editada, mas: ' . implode(' ', $avisos));
        }
        Yii::$app->session->setFlash('success', 'Reclamação editada com sucesso. A data de abertura foi atualizada; o protocolo continua o mesmo.');
        return $this->redirect(['/site/detalhe', 'id' => $id]);
    }

    /**
     * Salva as fotos enviadas (até $limite, no máximo 5 no total da reclamação, 10 MB cada, JPG/PNG/WEBP pelo conteúdo real do arquivo).
     * Falha de foto nunca derruba a reclamação: devolve a lista de avisos para o usuário.
     *
     * @return string[]
     */
    private function salvarFotos(Reclamacao $model, int $limite = 5): array
    {
        $avisos = [];
        try {
            $enviadas = \yii\web\UploadedFile::getInstancesByName('fotos');
            if (empty($enviadas) || !$model->id) {
                return [];
            }
            $uploadDir = Yii::getAlias('@webroot') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'reclamacoes' . DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $extMap  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $aceitas = 0;
            foreach ($enviadas as $file) {
                $nome = mb_substr((string) $file->name, 0, 60, 'UTF-8');
                if ($file->error === UPLOAD_ERR_INI_SIZE || $file->error === UPLOAD_ERR_FORM_SIZE
                    || $file->size > 10 * 1024 * 1024) {
                    $avisos[] = "$nome: maior que 10 MB.";
                    continue;
                }
                if ($file->error !== UPLOAD_ERR_OK) {
                    $avisos[] = "$nome: não foi possível enviar.";
                    continue;
                }
                if ($file->size === 0) {
                    $avisos[] = "$nome: arquivo vazio.";
                    continue;
                }
                if ($aceitas >= $limite) {
                    $avisos[] = "$nome: limite de 5 fotos por reclamação.";
                    continue;
                }
                // Tipo pelo CONTEÚDO do arquivo, nunca pelo que o navegador declara.
                $mime = function_exists('mime_content_type') ? (string) @mime_content_type($file->tempName) : '';
                if (!isset($extMap[$mime])) {
                    $avisos[] = "$nome: formato não aceito (use JPG, PNG ou WEBP).";
                    continue;
                }
                $fileName = $model->id . '_' . uniqid() . '.' . $extMap[$mime];
                if (!$file->saveAs($uploadDir . $fileName)) {
                    $avisos[] = "$nome: não foi possível salvar.";
                    continue;
                }
                try {
                    $foto                = new ReclamacaoFoto();
                    $foto->reclamacao_id = $model->id;
                    $foto->caminho       = $fileName;
                    $foto->nome_original = mb_substr((string) $file->name, 0, 255, 'UTF-8');
                    $foto->mime_type     = $mime;
                    $foto->tamanho_bytes = (int) $file->size;
                    if ($foto->save()) {
                        $aceitas++;
                        continue;
                    }
                    Yii::error('Erro ao salvar ReclamacaoFoto: ' . json_encode($foto->errors), 'reclamar');
                } catch (\Throwable $e) {
                    Yii::error('Erro ao salvar ReclamacaoFoto: ' . $e->getMessage(), 'reclamar');
                }
                @unlink($uploadDir . $fileName);
                $avisos[] = "$nome: não foi possível salvar.";
            }
        } catch (\Throwable $e) {
            Yii::error('Erro ao salvar fotos: ' . $e->getMessage(), 'reclamar');
            $avisos[] = 'Algumas fotos não puderam ser salvas.';
        }
        return $avisos;
    }

    /**
     * Consultar status de reclamação.
     *
     * @return string
     */
    public function actionConsultar()
    {
        $this->layout = Yii::$app->user->isGuest ? 'main' : 'sidebar';

        $bruto     = Yii::$app->request->get('protocolo', '');
        $protocolo = is_string($bruto) ? trim($bruto) : '';
        $cidadaoId = Yii::$app->user->isGuest ? null : (int) Yii::$app->user->id;

        $query = Reclamacao::find()->with(['categoria']);

        if ($protocolo !== '') {
            $query->andWhere(['protocolo' => strtoupper($protocolo)]);
        }

        // "Minhas reclamações": só as do usuário logado
        $minhas = $cidadaoId !== null && Yii::$app->request->get('minhas') === '1';
        if ($minhas) {
            $query->andWhere(['cidadao_id' => $cidadaoId]);
        }

        // Filtro por localização (UF e/ou cidade). Valores que não são texto são ignorados.
        $ufBruto     = Yii::$app->request->get('uf', '');
        $cidadeBruta = Yii::$app->request->get('cidade', '');
        $uf     = is_string($ufBruto) ? strtoupper(trim($ufBruto)) : '';
        $cidade = is_string($cidadeBruta) ? mb_substr(trim($cidadeBruta), 0, 100, 'UTF-8') : '';
        if (!in_array($uf, Reclamacao::UFS, true)) {
            $uf = '';
        }
        if ($uf !== '') {
            $query->andWhere(['uf' => $uf]);
        }
        if ($cidade !== '') {
            $query->andWhere(['like', 'cidade', $cidade]);
        }

        $reclamacoes = $query->orderBy(['id' => SORT_DESC])->limit(100)->all();

        // Quantidade de comentários visíveis por reclamação (se a tabela ainda não existe, a lista segue sem o número).
        $qtdComentarios = [];
        try {
            $qtdComentarios = ReclamacaoComentario::contagemPublica(array_map(static fn($r) => (int) $r->id, $reclamacoes));
        } catch (\Throwable $e) {
            Yii::warning('Comentários indisponíveis: ' . $e->getMessage(), 'app');
        }

        // Cidades que já têm reclamações (para o seletor do filtro).
        try {
            $cidadesComReclamacao = (new \yii\db\Query())
            ->select(['uf', 'cidade'])
            ->from(Reclamacao::tableName())
            ->where(['and', ['not', ['cidade' => null]], ['<>', 'cidade', '']])
            ->groupBy(['uf', 'cidade'])
            ->orderBy(['uf' => SORT_ASC, 'cidade' => SORT_ASC])
            ->limit(500)
            ->all();
        } catch (\yii\db\Exception $e) {
            Yii::error($e->getMessage(), 'app');
            $cidadesComReclamacao = []; // coluna ainda não migrada: o Consultar segue funcionando
        }

        // Rua/número/CEP só para o autor e para a gestão; o público vê cidade/UF e bairro.
        $verEndereco = !Yii::$app->user->isGuest && Yii::$app->user->identity->isGestor();

        return $this->render('consultar', [
            'verEndereco' => $verEndereco,
            'minhas'      => $minhas,
            'reclamacoes' => $reclamacoes,
            'qtdComentarios' => $qtdComentarios,
            'protocolo'   => $protocolo,
            'cidadaoId'   => $cidadaoId,
            'uf'          => $uf,
            'cidade'      => $cidade,
            'cidadesComReclamacao' => $cidadesComReclamacao,
        ]);
    }

    /**
     * Dashboard do cidadão logado.
     */
    public function actionDashboard()
    {
        $this->layout = 'sidebar';
        $cidadao   = Yii::$app->user->identity;
        $cidadaoId = Yii::$app->user->id;

        $total     = Reclamacao::find()->where(['cidadao_id' => $cidadaoId])->count();
        $pendentes = Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_PENDENTE])->count();
        $andamento = Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_ANDAMENTO])->count();
        $resolvidas= Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_RESOLVIDA])->count();

        $recentes = Reclamacao::find()
            ->with(['categoria'])
            ->where(['cidadao_id' => $cidadaoId])
            ->orderBy(['id' => SORT_DESC])
            ->limit(5)
            ->all();

        return $this->render('dashboard', [
            'cidadao'    => $cidadao,
            'total'      => (int) $total,
            'pendentes'  => (int) $pendentes,
            'andamento'  => (int) $andamento,
            'resolvidas' => (int) $resolvidas,
            'recentes'   => $recentes,
        ]);
    }

    /**
     * Criar conta de cidadão.
     */
    public function actionRegistrar()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->redirect(['/site/dashboard']);
        }

        $model = new Cidadao();
        $model->scenario = 'cadastro';

        if ($model->load(Yii::$app->request->post())) {
            // Limite de cadastros por IP (evita contas falsas em massa): 30 envios por hora.
            $chaveCadastro = 'registrar_ip_' . Throttle::ip();
            if (Throttle::bloqueado($chaveCadastro, 30)) {
                $model->addError('email', 'Muitas tentativas de cadastro. Tente novamente mais tarde.');
                return $this->render('registrar', ['model' => $model]);
            }
            Throttle::registrar($chaveCadastro, 3600);

            $model->setPassword(is_string($model->senha) ? $model->senha : '');
            $model->generateAuthKey();
            $model->ativo = 1;

            if ($model->save()) {
                Yii::$app->session->setFlash('success',
                    'Conta criada com sucesso! Acesse com seu e-mail e senha.'
                );
                return $this->redirect(['/site/login']);
            }
        }

        return $this->render('registrar', [
            'model' => $model,
        ]);
    }

    /**
     * Troca de senha do usuário logado.
     */
    public function actionAlterarSenha()
    {
        $this->layout = 'sidebar';
        $model = new AlterarSenhaForm();

        if ($model->load(Yii::$app->request->post()) && $model->salvar()) {
            Yii::$app->session->setFlash('success', 'Senha alterada com sucesso.');
            return $this->redirect(['/site/perfil']);
        }
        $model->atual = $model->nova = $model->confirmar = '';

        return $this->render('alterar-senha', ['model' => $model]);
    }

    /**
     * Pede o link de recuperação de senha por e-mail.
     * A resposta é sempre a mesma, exista ou não o e-mail (não revela quem tem conta).
     */
    public function actionEsqueciSenha()
    {
        $enviado = false;
        $erro = null;

        if (Yii::$app->request->isPost) {
            $postEmail = Yii::$app->request->post('email', '');
            $email = is_string($postEmail) ? trim($postEmail) : '';
            $inicio = microtime(true);
            $chaveIp = 'esqueci_ip_' . Throttle::ip();
            $chaveEmail = 'esqueci_email_' . mb_strtolower($email);

            if (!Mailer::configurado()) {
                $erro = 'A recuperação por e-mail ainda não está ativada neste ambiente. Fale com o administrador.';
            } elseif (!(new \yii\validators\EmailValidator())->validate($email)) {
                $erro = 'Informe um e-mail válido.';
            } elseif (Throttle::bloqueado($chaveIp, 15) || Throttle::bloqueado($chaveEmail, 5)) {
                $erro = 'Muitos pedidos. Tente novamente em 1 hora.';
            } else {
                Throttle::registrar($chaveIp, 3600);
                Throttle::registrar($chaveEmail, 3600);
                $user = Cidadao::findByUsername($email);
                // findByUsername aceita usuário ou e-mail; aqui só vale e-mail.
                if ($user !== null && strcasecmp((string) $user->email, $email) === 0) {
                    $link = Yii::$app->params['baseUrl'] . '/index.php?r=site%2Fredefinir-senha&t=' . $user->gerarTokenReset();
                    $nome = Html::encode((string) ($user->nome_completo ?: $user->username));
                    $html = '<p>Olá, ' . $nome . '.</p>'
                        . '<p>Recebemos um pedido para redefinir a senha da sua conta no ReclamaMunicipal. '
                        . 'O link abaixo vale por 1 hora e só pode ser usado uma vez:</p>'
                        . '<p><a href="' . Html::encode($link) . '">Criar nova senha</a></p>'
                        . '<p>Se você não pediu isso, ignore este e-mail: sua senha continua a mesma.</p>';
                    Mailer::enviar((string) $user->email, 'Redefinição de senha — ReclamaMunicipal', $html);
                }
                $enviado = true;
                // Tempo de resposta constante: não revela se o e-mail tem conta.
                $resto = 3.5 - (microtime(true) - $inicio);
                if ($resto > 0) {
                    usleep((int) ($resto * 1000000));
                }
            }
        }

        return $this->render('esqueci-senha', ['enviado' => $enviado, 'erro' => $erro]);
    }

    /**
     * Define a nova senha a partir do link recebido por e-mail.
     */
    public function actionRedefinirSenha()
    {
        $req = Yii::$app->request;
        $bruto = $req->isPost ? $req->post('t', '') : $req->get('t', '');
        $token = is_string($bruto) ? $bruto : '';
        // O token está na URL: não enviar como referência para outros sites.
        Yii::$app->response->headers->set('Referrer-Policy', 'no-referrer');
        $user = $token !== '' ? Cidadao::findByTokenReset($token) : null;

        if ($user === null) {
            Yii::$app->session->setFlash('error', 'Link inválido ou expirado. Peça um novo.');
            return $this->redirect(['/site/esqueci-senha']);
        }

        $model = new RedefinirSenhaForm();
        if ($model->load($req->post()) && $model->validate()) {
            $user->setPassword((string) $model->nova);
            $user->generateAuthKey();
            if ($user->save(false, ['senha_hash', 'auth_key', 'updated_at'])) {
                Yii::$app->session->setFlash('success', 'Senha redefinida. Entre com a nova senha.');
                return $this->redirect(['/site/login']);
            }
            $model->addError('nova', 'Não foi possível salvar. Tente novamente.');
        }
        $model->nova = $model->confirmar = '';

        return $this->render('redefinir-senha', ['model' => $model, 'token' => $token]);
    }

    /**
     * Detalhe público de uma reclamação.
     */
    public function actionDetalhe(int $id): string
    {
        $this->layout = Yii::$app->user->isGuest ? 'main' : 'sidebar';

        $cidadaoId = Yii::$app->user->isGuest ? null : (int) Yii::$app->user->id;

        $query = Reclamacao::find()
            ->with(['categoria', 'fotos', 'historico'])
            ->where(['id' => $id]);

        // Cidadão logado só vê detalhe completo da própria reclamação;
        // visitantes veem qualquer reclamação (leitura pública)
        $reclamacao = $query->one();

        if ($reclamacao === null) {
            throw new \yii\web\NotFoundHttpException('Reclamação não encontrada.');
        }

        $isOwner = $cidadaoId !== null && (int) $reclamacao->cidadao_id === $cidadaoId;

        // Evidências do gestor — requer migration 003_gestao_reclamacao.sql
        $evidencias = [];
        try {
            $evidencias = $reclamacao->evidencias;
        } catch (\Exception $e) {
            Yii::warning('RECLAMACAO_EVIDENCIA não encontrada. Execute migration 003.', 'app');
        }

        // Nome do gestor responsável por cada atualização (só gestores, nunca o autor da reclamação)
        $usernames = array_values(array_unique(array_filter(array_map(
            static fn($h) => (string) $h->gestor,
            $reclamacao->historico
        ))));
        $nomesGestor = [];
        if ($usernames !== []) {
            try {
                $nomesGestor = Cidadao::find()
                    ->select(['nome_completo', 'username'])
                    ->where(['username' => $usernames, 'permissao' => 2])
                    ->indexBy('username')
                    ->column();
            } catch (\Throwable $e) {
                Yii::warning('Não foi possível carregar nomes de gestores: ' . $e->getMessage(), 'app');
            }
        }

        // Comentários (null = tabela ainda não migrada: a seção some, o detalhe segue funcionando)
        $comentarios = null;
        try {
            $pg = Yii::$app->request->get('cpag', '1');
            $pg = is_string($pg) && ctype_digit($pg) && strlen($pg) < 7 ? (int) $pg : 1;
            $comentarios = ReclamacaoComentario::listar((int) $reclamacao->id, 'publico', $cidadaoId, $pg);
            $comentarios['denunciados'] = [];
            if ($cidadaoId !== null && $comentarios['itens']) {
                try {
                    $comentarios['denunciados'] = ComentarioDenuncia::find()->select('comentario_id')
                        ->where(['cidadao_id' => $cidadaoId, 'comentario_id' => array_map(static fn($c) => (int) $c->id, $comentarios['itens'])])
                        ->column();
                } catch (\Throwable $e) {
                    Yii::warning('Denúncias indisponíveis: ' . $e->getMessage(), 'app');
                }
            }
        } catch (\Throwable $e) {
            Yii::warning('Comentários indisponíveis: ' . $e->getMessage(), 'app');
            $comentarios = null;
        }

        return $this->render('detalhe', [
            'comentarios' => $comentarios,
            'reclamacao'  => $reclamacao,
            'evidencias'  => $evidencias,
            'isOwner'     => $isOwner,
            'nomesGestor' => $nomesGestor,
        ]);
    }

    // ── Comentários ──────────────────────────────────────────────────────

    private function reclamacaoOu404(int $id): Reclamacao
    {
        $rec = Reclamacao::findOne(['id' => $id]);
        if ($rec === null) {
            throw new \yii\web\NotFoundHttpException('Reclamação não encontrada.');
        }
        return $rec;
    }

    private function voltarAosComentarios(int $reclamacaoId)
    {
        return $this->redirect(['/site/detalhe', 'id' => $reclamacaoId, '#' => 'comentarios']);
    }

    private function comentariosIndisponiveis(\Throwable $e, int $reclamacaoId)
    {
        Yii::error('Falha em comentários: ' . $e->getMessage(), 'comentarios');
        Yii::$app->session->setFlash('error', 'Não foi possível concluir agora. Tente novamente em instantes.');
        return $reclamacaoId > 0 ? $this->voltarAosComentarios($reclamacaoId) : $this->redirect(['/site/consultar']);
    }

    /** Publica um comentário (POST, usuário logado). Aparece na hora, sem aprovação. */
    public function actionComentar(int $id)
    {
        $rec = $this->reclamacaoOu404($id);
        $uid = (int) Yii::$app->user->id;
        $flash = Yii::$app->session;
        $post = Yii::$app->request->post();

        [$texto, $erro] = ReclamacaoComentario::normalizarTexto($post['texto'] ?? null);
        if ($erro !== null) {
            $flash->set('comentarioErro', $erro);
            $flash->set('comentarioTexto', is_string($post['texto'] ?? null) ? mb_substr($post['texto'], 0, 2000, 'UTF-8') : '');
            return $this->voltarAosComentarios($id);
        }
        $parece = ($post['parece_resolvido'] ?? '') === '1' ? 1 : 0;

        // Limite: 10 comentários por hora por usuário e 30 por hora por IP (mesma ordem de grandeza do cadastro).
        $chaveU = 'comentario_user_' . $uid;
        $chaveIp = 'comentario_ip_' . Throttle::ip();
        if (Throttle::bloqueado($chaveU, 10) || Throttle::bloqueado($chaveIp, 30)) {
            $flash->set('comentarioErro', 'Você enviou muitos comentários em pouco tempo. Aguarde um pouco e tente de novo.');
            $flash->set('comentarioTexto', $texto);
            return $this->voltarAosComentarios($id);
        }

        try {
            // Evita duplicar o mesmo texto do mesmo usuário na mesma reclamação (duplo clique / reenvio).
            $repetido = ReclamacaoComentario::find()->where([
                'reclamacao_id' => $id, 'cidadao_id' => $uid, 'texto' => $texto,
            ])->exists();
            if ($repetido) {
                $flash->set('comentarioErro', 'Você já enviou esse mesmo comentário.');
                return $this->voltarAosComentarios($id);
            }
            $c = new ReclamacaoComentario();
            $c->reclamacao_id = (int) $rec->id;
            $c->cidadao_id = $uid;
            $c->texto = $texto;
            $c->parece_resolvido = $parece;
            $c->oculto = 0;
            $c->save(false);
        } catch (\Throwable $e) {
            return $this->comentariosIndisponiveis($e, $id);
        }
        Throttle::registrar($chaveU, 3600);
        Throttle::registrar($chaveIp, 3600);
        $flash->setFlash('success', 'Comentário publicado.');
        return $this->voltarAosComentarios($id);
    }

    /** O autor do comentário apaga o próprio (apaga de verdade, com as denúncias). */
    public function actionComentarioApagar(int $id)
    {
        $uid = (int) Yii::$app->user->id;
        try {
            $c = ReclamacaoComentario::findOne(['id' => $id]);
        } catch (\Throwable $e) {
            return $this->comentariosIndisponiveis($e, 0);
        }
        if ($c === null) {
            throw new \yii\web\NotFoundHttpException('Comentário não encontrado.');
        }
        if ((int) $c->cidadao_id !== $uid) {
            throw new \yii\web\ForbiddenHttpException('Você só pode apagar os seus próprios comentários.');
        }
        $recId = (int) $c->reclamacao_id;
        try {
            $t = Yii::$app->db->beginTransaction();
            ComentarioDenuncia::deleteAll(['comentario_id' => $id]);
            ReclamacaoComentario::deleteAll(['id' => $id, 'cidadao_id' => $uid]);
            $t->commit();
        } catch (\Throwable $e) {
            if (isset($t) && $t->getIsActive()) {
                $t->rollBack();
            }
            return $this->comentariosIndisponiveis($e, $recId);
        }
        Yii::$app->session->setFlash('success', 'Comentário apagado.');
        return $this->voltarAosComentarios($recId);
    }

    /** Denuncia o comentário de outra pessoa (uma vez por usuário). A gestão vê a contagem. */
    public function actionComentarioDenunciar(int $id)
    {
        $uid = (int) Yii::$app->user->id;
        try {
            $c = ReclamacaoComentario::findOne(['id' => $id]);
        } catch (\Throwable $e) {
            return $this->comentariosIndisponiveis($e, 0);
        }
        if ($c === null) {
            throw new \yii\web\NotFoundHttpException('Comentário não encontrado.');
        }
        $recId = (int) $c->reclamacao_id;
        if ((int) $c->cidadao_id === $uid) {
            Yii::$app->session->setFlash('error', 'Você não pode denunciar o seu próprio comentário.');
            return $this->voltarAosComentarios($recId);
        }
        if ((int) $c->oculto === 1) {
            throw new \yii\web\NotFoundHttpException('Comentário não encontrado.');
        }
        $chave = 'denuncia_user_' . $uid;
        if (Throttle::bloqueado($chave, 30)) {
            Yii::$app->session->setFlash('error', 'Muitas denúncias em pouco tempo. Tente novamente mais tarde.');
            return $this->voltarAosComentarios($recId);
        }
        try {
            if (!ComentarioDenuncia::find()->where(['comentario_id' => $id, 'cidadao_id' => $uid])->exists()) {
                $d = new ComentarioDenuncia();
                $d->comentario_id = $id;
                $d->cidadao_id = $uid;
                try {
                    $d->save(false);
                } catch (\yii\db\IntegrityException $e) {
                    // Só duplicata (denúncia simultânea do mesmo usuário) é ignorada; outras violações (FK) propagam.
                    $info = $e->errorInfo ?? [];
                    $dup = ($info[0] ?? null) === '23000'
                        && ((int) ($info[1] ?? 0) === 1062 || stripos($e->getMessage(), 'UNIQUE constraint') !== false);
                    if (!$dup) {
                        throw $e;
                    }
                }
                Throttle::registrar($chave, 3600);
            }
        } catch (\Throwable $e) {
            return $this->comentariosIndisponiveis($e, $recId);
        }
        Yii::$app->session->setFlash('success', 'Denúncia enviada. A gestão vai analisar o comentário.');
        return $this->voltarAosComentarios($recId);
    }

    /**
     * Perfil do usuário logado.
     *
     * @return string
     */
    public function actionPerfil()
    {
        $this->layout = 'sidebar';
        $cidadaoId = (int) Yii::$app->user->id;

        $total     = (int) Reclamacao::find()->where(['cidadao_id' => $cidadaoId])->count();
        $resolvidas = (int) Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_RESOLVIDA])->count();
        $andamento  = (int) Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_ANDAMENTO])->count();
        $pendentes  = (int) Reclamacao::find()->where(['cidadao_id' => $cidadaoId, 'status_rec' => Reclamacao::STATUS_PENDENTE])->count();
        $respondidas = $total > 0 ? round((($total - $pendentes) / $total) * 100) : 0;

        $recentes = Reclamacao::find()
            ->with(['categoria'])
            ->where(['cidadao_id' => $cidadaoId])
            ->orderBy(['id' => SORT_DESC])
            ->limit(5)
            ->all();

        return $this->render('perfil', [
            'total'       => $total,
            'resolvidas'  => $resolvidas,
            'andamento'   => $andamento,
            'respondidas' => $respondidas,
            'recentes'    => $recentes,
        ]);
    }

    /**
     * Fale Conosco — página pública.
     */
    public function actionFaleConosco()
    {
        $this->layout = Yii::$app->user->isGuest ? 'main' : 'sidebar';

        $texto = static function (string $campo): string {
            $v = Yii::$app->request->post($campo, '');
            return is_string($v) ? trim($v) : '';
        };
        $nome     = $texto('nome');
        $email    = $texto('email');
        $assunto  = $texto('assunto');
        $mensagem = $texto('mensagem');

        if (Yii::$app->request->isPost) {
            $erros = [];
            if ($nome === '')     $erros[] = 'Nome é obrigatório.';
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';
            if ($assunto === '')  $erros[] = 'Assunto é obrigatório.';
            if ($mensagem === '') $erros[] = 'Mensagem é obrigatória.';
            if (mb_strlen($nome, 'UTF-8') > 100)      $erros[] = 'Nome: máximo de 100 caracteres.';
            if (mb_strlen($email, 'UTF-8') > 254)     $erros[] = 'E-mail: máximo de 254 caracteres.';
            if (mb_strlen($assunto, 'UTF-8') > 120)   $erros[] = 'Assunto: máximo de 120 caracteres.';
            if (mb_strlen($mensagem, 'UTF-8') > 5000) $erros[] = 'Mensagem: máximo de 5000 caracteres.';

            if (empty($erros)) {
                // Entrega: e-mail (Brevo) para a caixa da equipe. Limites protegem a cota diária de e-mails
                // (a mesma serve à recuperação de senha).
                $chaveIp = 'contato_ip_' . Throttle::ip();
                if (!Mailer::configurado()) {
                    Yii::$app->session->setFlash('warning', 'O Fale Conosco ainda não está ativo nesta versão de testes, então sua mensagem NÃO foi enviada. Para falar com a equipe do beta, use o canal que combinamos com você.');
                } elseif (Throttle::bloqueado($chaveIp, 5) || Throttle::bloqueado('contato_global', 30)) {
                    Yii::$app->session->setFlash('error', 'Muitas mensagens enviadas. Tente novamente mais tarde.');
                } else {
                    Throttle::registrar($chaveIp, 3600);
                    Throttle::registrar('contato_global', 86400);
                    $assuntoLimpo = trim(preg_replace('/\s+/', ' ', $assunto));
                    $corpo = '<p><strong>Nome:</strong> ' . Html::encode($nome) . '<br><strong>E-mail:</strong> ' . Html::encode($email)
                        . '<br><strong>Assunto:</strong> ' . Html::encode($assuntoLimpo) . '</p><p>' . nl2br(Html::encode($mensagem)) . '</p>';
                    if (Mailer::enviar((string) getenv('MAIL_FROM'), '[Fale Conosco] ' . $assuntoLimpo, $corpo, $email)) {
                        Yii::$app->session->setFlash('success', 'Mensagem enviada com sucesso! Entraremos em contato em breve.');
                        return $this->redirect(['/site/fale-conosco']);
                    }
                    Yii::$app->session->setFlash('error', 'Não foi possível enviar agora. Seus dados foram mantidos; tente novamente em instantes.');
                }
            } else {
                Yii::$app->session->setFlash('error', implode(' ', $erros));
            }
        }

        return $this->render('fale-conosco', [
            'nome'     => $nome,
            'email'    => $email,
            'assunto'  => $assunto,
            'mensagem' => $mensagem,
        ]);
    }
}

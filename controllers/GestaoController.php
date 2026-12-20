<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;
use yii\data\ActiveDataProvider;
use app\models\Reclamacao;
use app\models\ReclamacaoHistorico;
use app\models\ReclamacaoEvidencia;
use app\models\ReclamacaoComentario;
use app\models\ComentarioDenuncia;
use yii\bootstrap5\Html;

class GestaoController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'],
                    ],
                ],
            ],
            'verbs' => [
                'class'   => VerbFilter::class,
                'actions' => [
                    'atualizar' => ['POST'],
                    'comentario-ocultar' => ['POST'],
                    'comentario-excluir' => ['POST'],
                ],
            ],
        ];
    }

    /**
     * Verifica se o usuário logado é gestor (permissao = 2).
     * @throws ForbiddenHttpException
     */
    private function checkGestor(): void
    {
        $identity = Yii::$app->user->identity;
        if (!$identity || !$identity->isGestor()) {
            throw new ForbiddenHttpException('Apenas gestores podem acessar esta área.');
        }
    }

    /**
     * Lista todas as reclamações com filtro por status.
     */
    public function actionIndex(): string
    {
        $this->layout = 'sidebar';
        $this->checkGestor();

        $statusFiltro = Yii::$app->request->get('status');
        $statusValidos = [
            Reclamacao::STATUS_PENDENTE,
            Reclamacao::STATUS_ANDAMENTO,
            Reclamacao::STATUS_RESOLVIDA,
            Reclamacao::STATUS_ARQUIVADA,
        ];
        if (!in_array($statusFiltro, $statusValidos, true)) {
            $statusFiltro = null;
        }

        $query = Reclamacao::find()
            ->with(['cidadao', 'categoria'])
            ->orderBy(['id' => SORT_DESC]);

        if ($statusFiltro !== null) {
            $query->andWhere(['status_rec' => $statusFiltro]);
        }

        // Filtro por cidade (texto; valores que não são texto são ignorados)
        $cidadeBruta = Yii::$app->request->get('cidade', '');
        $cidadeFiltro = is_string($cidadeBruta) ? mb_substr(trim($cidadeBruta), 0, 100, 'UTF-8') : '';
        if ($cidadeFiltro !== '') {
            $query->andWhere(['like', 'cidade', $cidadeFiltro]);
        }

        $provider = new ActiveDataProvider([
            'query'      => $query,
            'key'        => 'id',
            'pagination' => ['pageSize' => 20],
        ]);

        $totais = [
            'total'     => (int) Reclamacao::find()->count(),
            'pendentes' => (int) Reclamacao::find()->where(['status_rec' => Reclamacao::STATUS_PENDENTE])->count(),
            'andamento' => (int) Reclamacao::find()->where(['status_rec' => Reclamacao::STATUS_ANDAMENTO])->count(),
            'resolvidas'=> (int) Reclamacao::find()->where(['status_rec' => Reclamacao::STATUS_RESOLVIDA])->count(),
        ];

        // Destaques de comentários por reclamação da página (tabelas ausentes: segue sem o destaque).
        $destaques = ['sugere' => [], 'denunciados' => [], 'comentarios' => []];
        $ids = array_map(static fn($m) => (int) $m->id, $provider->getModels());
        foreach (['comentarios' => 'contagemPublica', 'sugere' => 'contagemSugereResolvido', 'denunciados' => 'contagemDenunciados'] as $chave => $metodo) {
            try {
                $destaques[$chave] = ReclamacaoComentario::$metodo($ids);
            } catch (\Throwable $e) {
                Yii::warning("Destaque '$chave' indisponível: " . $e->getMessage(), 'gestao');
            }
        }

        return $this->render('index', [
            'destaques'    => $destaques,
            'provider'     => $provider,
            'statusFiltro' => $statusFiltro,
            'cidadeFiltro' => $cidadeFiltro,
            'totais'       => $totais,
        ]);
    }

    /**
     * Exibe detalhes de uma reclamação para o gestor gerenciar.
     */
    public function actionVisualizar(int $id): string
    {
        $this->layout = 'sidebar';
        $this->checkGestor();

        $reclamacao = $this->findModel($id);
        $reclamacao->cidadao;
        $reclamacao->categoria;
        $reclamacao->fotos;
        $reclamacao->historico;

        // Evidências só carregadas se tabela existir
        $evidencias = [];
        try {
            $evidencias = $reclamacao->evidencias;
        } catch (\Exception $e) {
            // tabela RECLAMACAO_EVIDENCIA ainda não existe (migration pendente)
        }

        $comentarios = null;
        try {
            $pg = Yii::$app->request->get('cpag', '1');
            $pg = is_string($pg) && ctype_digit($pg) && strlen($pg) < 7 ? (int) $pg : 1;
            $comentarios = ReclamacaoComentario::listar((int) $reclamacao->id, 'gestao', null, $pg);
            $ids = array_map(static fn($c) => (int) $c->id, $comentarios['itens']);
            $comentarios['denuncias'] = [];
            $comentarios['sugere'] = 0;
            if ($ids) {
                try {
                    $rows = (new \yii\db\Query())->select(['comentario_id', 'n' => 'COUNT(*)'])
                        ->from(ComentarioDenuncia::tableName())->where(['comentario_id' => $ids])
                        ->groupBy('comentario_id')->all();
                    foreach ($rows as $r) {
                        $comentarios['denuncias'][(int) $r['comentario_id']] = (int) $r['n'];
                    }
                } catch (\Throwable $e) {
                    Yii::warning('Denúncias indisponíveis: ' . $e->getMessage(), 'gestao');
                }
            }
            try {
                $comentarios['sugere'] = ReclamacaoComentario::contagemSugereResolvido([(int) $reclamacao->id])[(int) $reclamacao->id] ?? 0;
            } catch (\Throwable $e) {
                Yii::warning('Selo sugere indisponível: ' . $e->getMessage(), 'gestao');
            }
        } catch (\Throwable $e) {
            Yii::warning('Comentários indisponíveis: ' . $e->getMessage(), 'gestao');
            $comentarios = null;
        }

        return $this->render('visualizar', [
            'comentarios' => $comentarios,
            'reclamacao' => $reclamacao,
            'evidencias' => $evidencias,
        ]);
    }

    /**
     * Atualiza status, valor gasto, observação e adiciona evidências (POST).
     */
    public function actionAtualizar(int $id): Response
    {
        $this->checkGestor();
        $reclamacao = $this->findModel($id);

        $statusAnterior = (string) $reclamacao->status_rec;
        $novoStatus     = Yii::$app->request->post('status_rec');
        $observacaoBruta = Yii::$app->request->post('observacao', '');
        $observacao     = is_string($observacaoBruta) ? trim(str_replace(["\r\n", "\r"], "\n", $observacaoBruta)) : '';
        $valorGastoPost = Yii::$app->request->post('valor_gasto');

        // Campos de texto precisam chegar como texto e dentro dos limites das colunas.
        if (!is_string($observacaoBruta) || !is_string($novoStatus ?? '') || !is_scalar($valorGastoPost ?? '')) {
            Yii::$app->session->setFlash('error', 'Dados inválidos no formulário.');
            return $this->redirect(['/gestao/visualizar', 'id' => $id]);
        }
        $tamanhoObs = mb_strlen($observacao, 'UTF-8');
        if ($tamanhoObs > 1000) {
            Yii::$app->session->setFlash('error', "Observação: máximo de 1000 caracteres (você digitou {$tamanhoObs}). Nada foi alterado.");
            return $this->redirect(['/gestao/visualizar', 'id' => $id]);
        }

        $statusValidos = [
            Reclamacao::STATUS_PENDENTE,
            Reclamacao::STATUS_ANDAMENTO,
            Reclamacao::STATUS_RESOLVIDA,
            Reclamacao::STATUS_ARQUIVADA,
        ];

        if ($novoStatus !== null && $novoStatus !== '') {
            if (!in_array($novoStatus, $statusValidos, true)) {
                Yii::$app->session->setFlash('error', 'Status inválido. Nada foi alterado.');
                return $this->redirect(['/gestao/visualizar', 'id' => $id]);
            }
            $reclamacao->status_rec = $novoStatus;
        }

        // Valor gasto — apenas se coluna existir (migration 003)
        if (in_array('valor_gasto', $reclamacao->attributes(), true)
            && $valorGastoPost !== null && $valorGastoPost !== '') {
            $valorNormalizado = str_replace(',', '.', (string) $valorGastoPost);
            if (!is_numeric($valorNormalizado) || (float) $valorNormalizado < 0 || (float) $valorNormalizado > 99999999.99) {
                Yii::$app->session->setFlash('error', 'Valor gasto inválido: informe um número entre 0 e 99.999.999,99. Nada foi alterado.');
                return $this->redirect(['/gestao/visualizar', 'id' => $id]);
            }
            $reclamacao->valor_gasto = round((float) $valorNormalizado, 2);
        }

        if ($reclamacao->save(false)) {
            // Registrar histórico se status mudou
            if ($statusAnterior !== (string) $reclamacao->status_rec) {
                $hist = new ReclamacaoHistorico();
                $hist->reclamacao_id   = (int) $reclamacao->id;
                $hist->status_anterior = $statusAnterior;
                $hist->status_novo     = (string) $reclamacao->status_rec;
                $hist->observacao      = $observacao !== '' ? $observacao : null;
                $hist->gestor          = (string) Yii::$app->user->identity->username;
                $hist->save(false);
            } elseif ($observacao !== '') {
                // Registro de observação sem mudança de status
                $hist = new ReclamacaoHistorico();
                $hist->reclamacao_id   = (int) $reclamacao->id;
                $hist->status_anterior = $statusAnterior;
                $hist->status_novo     = $statusAnterior;
                $hist->observacao      = $observacao;
                $hist->gestor          = (string) Yii::$app->user->identity->username;
                $hist->save(false);
            }

            // Upload de evidências
            $files  = UploadedFile::getInstancesByName('evidencias');
            $avisos = [];
            foreach ($files as $file) {
                $aviso = $this->salvarEvidencia($file, (int) $reclamacao->id, $observacao !== '' ? $observacao : null);
                if ($aviso !== null) {
                    $avisos[] = $aviso;
                }
            }

            Yii::$app->session->setFlash('success', 'Reclamação atualizada com sucesso.');
            if ($avisos) {
                Yii::$app->session->setFlash('warning', 'Avisos sobre as evidências: ' . implode(' ', $avisos));
            }
        } else {
            Yii::$app->session->setFlash('error', 'Erro ao salvar. Tente novamente.');
        }

        return $this->redirect(['/gestao/visualizar', 'id' => $id]);
    }

    /** Oculta ou reexibe um comentário (POST ocultar='1'|'0'). Só gestor. Reexibir limpa as denúncias. */
    public function actionComentarioOcultar(int $id): Response
    {
        $this->checkGestor();
        $bruto = Yii::$app->request->post('ocultar');
        if ($bruto !== '0' && $bruto !== '1') {
            throw new \yii\web\BadRequestHttpException('Requisição inválida.');
        }
        $ocultar = $bruto === '1';
        $c = $this->comentarioOuNull($id);
        if ($c === false) {
            return $this->redirect(['/gestao/index']);
        }
        if ($c === null) {
            throw new NotFoundHttpException('Comentário não encontrado.');
        }
        $recId = (int) $c->reclamacao_id;
        try {
            $t = Yii::$app->db->beginTransaction();
            ReclamacaoComentario::updateAll(
                ['oculto' => $ocultar ? 1 : 0, 'oculto_por' => $ocultar ? (int) Yii::$app->user->id : null],
                ['id' => $id]
            );
            if (!$ocultar) {
                ComentarioDenuncia::deleteAll(['comentario_id' => $id]);
            }
            $t->commit();
            Yii::$app->session->setFlash('success', $ocultar ? 'Comentário ocultado do público.' : 'Comentário exibido novamente.');
        } catch (\Throwable $e) {
            if (isset($t) && $t->getIsActive()) {
                $t->rollBack();
            }
            Yii::error('Falha ao moderar comentário: ' . $e->getMessage(), 'gestao');
            Yii::$app->session->setFlash('error', 'Não foi possível concluir agora. Tente novamente.');
        }
        return $this->redirect(['/gestao/visualizar', 'id' => $recId, '#' => 'comentarios']);
    }

    /** Exclui de verdade um comentário e suas denúncias (remoção de dado pessoal de terceiro). Só gestor. */
    public function actionComentarioExcluir(int $id): Response
    {
        $this->checkGestor();
        $c = $this->comentarioOuNull($id);
        if ($c === false) {
            return $this->redirect(['/gestao/index']);
        }
        if ($c === null) {
            throw new NotFoundHttpException('Comentário não encontrado.');
        }
        $recId = (int) $c->reclamacao_id;
        try {
            $t = Yii::$app->db->beginTransaction();
            ComentarioDenuncia::deleteAll(['comentario_id' => $id]);
            ReclamacaoComentario::deleteAll(['id' => $id]);
            $t->commit();
            Yii::$app->session->setFlash('success', 'Comentário excluído definitivamente.');
        } catch (\Throwable $e) {
            if (isset($t) && $t->getIsActive()) {
                $t->rollBack();
            }
            Yii::error('Falha ao excluir comentário: ' . $e->getMessage(), 'gestao');
            Yii::$app->session->setFlash('error', 'Não foi possível concluir agora. Tente novamente.');
        }
        return $this->redirect(['/gestao/visualizar', 'id' => $recId, '#' => 'comentarios']);
    }

    /** Busca o comentário: model, null (não existe) ou false (tabela indisponível, com flash de erro). */
    private function comentarioOuNull(int $id)
    {
        try {
            return ReclamacaoComentario::findOne(['id' => $id]);
        } catch (\Throwable $e) {
            Yii::error('Comentários indisponíveis: ' . $e->getMessage(), 'gestao');
            Yii::$app->session->setFlash('error', 'Comentários indisponíveis no momento. Tente novamente mais tarde.');
            return false;
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function findModel(int $id): Reclamacao
    {
        $model = Reclamacao::findOne(['id' => $id]);
        if ($model === null) {
            throw new NotFoundHttpException('Reclamação não encontrada.');
        }
        return $model;
    }

    /**
     * Salva um arquivo de evidência em disco e cria o registro no banco.
     * Devolve um aviso (texto) quando a evidência não pôde ser salva, ou null se deu certo.
     */
    private function salvarEvidencia(UploadedFile $file, int $reclamacaoId, ?string $descricao): ?string
    {
        $nome = mb_substr((string) $file->name, 0, 60, 'UTF-8');

        if ($file->error === UPLOAD_ERR_INI_SIZE || $file->error === UPLOAD_ERR_FORM_SIZE
            || $file->size > 10 * 1024 * 1024) {
            return "$nome: maior que 10 MB.";
        }
        if ($file->error === UPLOAD_ERR_NO_FILE) {
            return null; // nenhum arquivo escolhido: não é erro
        }
        if ($file->error !== UPLOAD_ERR_OK || $file->size === 0) {
            return "$nome: arquivo inválido ou vazio.";
        }

        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime   = function_exists('mime_content_type') ? (string) @mime_content_type($file->tempName) : '';
        if (!isset($extMap[$mime])) {
            return "$nome: formato não aceito (use JPG, PNG ou WEBP).";
        }

        $uploadDir = Yii::getAlias('@webroot')
            . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . 'evidencias'
            . DIRECTORY_SEPARATOR;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $fileName = 'ev_' . $reclamacaoId . '_' . uniqid() . '.' . $extMap[$mime];
        if (!$file->saveAs($uploadDir . $fileName)) {
            return "$nome: não foi possível salvar.";
        }

        try {
            $ev = new ReclamacaoEvidencia();
            $ev->reclamacao_id = $reclamacaoId;
            $ev->caminho       = $fileName;
            $ev->descricao     = $descricao === null ? null : mb_substr($descricao, 0, 300, 'UTF-8');
            $ev->save(false);
        } catch (\Throwable $e) {
            Yii::error('Erro ao salvar evidência: ' . $e->getMessage(), 'gestao');
            @unlink($uploadDir . $fileName);
            return "$nome: não foi possível salvar.";
        }

        return ($descricao !== null && mb_strlen($descricao, 'UTF-8') > 300)
            ? "$nome: salva, mas a descrição foi cortada em 300 caracteres (a observação completa ficou no histórico)."
            : null;
    }
}

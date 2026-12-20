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
use app\models\Cidadao;

/**
 * Administração de usuários: gestores podem promover cidadãos a gestor
 * (permissao = 2) ou rebaixar gestores para cidadão (permissao = 1).
 */
class UsuariosController extends Controller
{
    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    ['allow' => true, 'roles' => ['@']],
                ],
            ],
            'verbs' => [
                'class'   => VerbFilter::class,
                'actions' => ['alterar-permissao' => ['POST']],
            ],
        ];
    }

    /** @throws ForbiddenHttpException */
    private function checkGestor(): void
    {
        $identity = Yii::$app->user->identity;
        if (!$identity || !$identity->isGestor()) {
            throw new ForbiddenHttpException('Apenas gestores podem acessar esta área.');
        }
    }

    public function actionIndex(): string
    {
        $this->layout = 'sidebar';
        $this->checkGestor();

        $usuarios = Cidadao::find()
            ->orderBy(['permissao' => SORT_DESC, 'nome_completo' => SORT_ASC])
            ->limit(500)
            ->all();

        return $this->render('index', ['usuarios' => $usuarios]);
    }

    public function actionAlterarPermissao(): Response
    {
        $this->checkGestor();

        $idBruto   = Yii::$app->request->post('id');
        $permBruta = Yii::$app->request->post('permissao');
        if (!is_scalar($idBruto) || !is_scalar($permBruta)) {
            throw new \yii\web\BadRequestHttpException('Dados inválidos.');
        }
        $id        = (int) $idBruto;
        $permissao = (int) $permBruta;

        if (!in_array($permissao, [1, 2], true)) {
            throw new \yii\web\BadRequestHttpException('Permissão inválida.');
        }

        $alvo = Cidadao::findOne($id);
        if ($alvo === null) {
            throw new NotFoundHttpException('Usuário não encontrado.');
        }

        if ((int) $alvo->id === (int) Yii::$app->user->id) {
            Yii::$app->session->setFlash('error', 'Você não pode alterar a sua própria permissão.');
            return $this->redirect(['index']);
        }

        if ($permissao === 1 && $alvo->isGestor()) {
            $gestores = (int) Cidadao::find()->where(['permissao' => 2])->count();
            if ($gestores <= 1) {
                Yii::$app->session->setFlash('error', 'Não é possível remover o último gestor.');
                return $this->redirect(['index']);
            }
        }

        $alvo->permissao = $permissao;
        if ($alvo->save(false, ['permissao', 'updated_at'])) {
            Yii::$app->session->setFlash(
                'success',
                $permissao === 2
                    ? 'Usuário promovido a gestor.'
                    : 'Usuário voltou a ser cidadão.'
            );
        } else {
            Yii::$app->session->setFlash('error', 'Não foi possível salvar a alteração.');
        }

        return $this->redirect(['index']);
    }
}

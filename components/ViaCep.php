<?php

namespace app\components;

use Yii;

/**
 * Consulta de CEP no ViaCEP (gratuito, sem chave), feita no servidor para que cidade e UF
 * venham sempre do CEP e não do que o navegador enviou.
 */
class ViaCep
{
    /**
     * @return array|false|null array ['cidade','uf','bairro','logradouro'] = CEP encontrado;
     *                          false = CEP não existe; null = serviço indisponível (timeout/erro).
     */
    public static function consultar(string $cep)
    {
        // Gancho para testes automatizados (sem rede): params['viaCepStub'] = [cep => array|false|null]
        $stub = (YII_ENV_TEST || getenv('ALLOW_VIACEP_STUB') === '1') ? (Yii::$app->params['viaCepStub'] ?? null) : null;
        if (is_array($stub)) {
            return array_key_exists($cep, $stub) ? $stub[$cep] : null;
        }
        if (!preg_match('/^\d{8}$/', $cep)) {
            return false;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"]]);
        $corpo = @file_get_contents("https://viacep.com.br/ws/{$cep}/json/", false, $ctx);
        if ($corpo === false) {
            Yii::warning('ViaCEP indisponível para consulta', 'app');
            return null;
        }
        $codigo = 0;
        if (!empty($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $codigo = (int) $m[1];
        }
        if ($codigo === 400) {
            return false;
        }
        $j = json_decode($corpo, true);
        if ($codigo !== 200 || !is_array($j)) {
            return null;
        }
        if (!empty($j['erro'])) {
            return false;
        }
        if (empty($j['localidade']) || empty($j['uf'])) {
            return null;
        }
        return [
            'cidade'     => (string) $j['localidade'],
            'uf'         => strtoupper((string) $j['uf']),
            'bairro'     => (string) ($j['bairro'] ?? ''),
            'logradouro' => (string) ($j['logradouro'] ?? ''),
        ];
    }
}

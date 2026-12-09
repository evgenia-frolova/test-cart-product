<?php

/**
 * экшн для api
 */

namespace app\controllers;

use app\exceptions\CartException;
use app\models\CartRequest;
use app\services\CartCalculator;
use app\services\CatalogRepository;
use Yii;
use yii\rest\Controller;
use yii\web\Response;

class CartController extends Controller
{
    public function behaviors(): array
    {
        $b = parent::behaviors();
        $b['contentNegotiator']['formats'] = [
            'application/json' => Response::FORMAT_JSON,
        ];
        return $b;
    }

    public function actionCalculate()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        try {
            $input = Yii::$app->request->getBodyParams();
            if (!is_array($input)) {
                throw new CartException('Body must be JSON object');
            }
            //проверяем, что пришли корректные параметры
            $req = CartRequest::fromArray($input);
            
            //формируем каталог из json файла
            $repo = new CatalogRepository(Yii::getAlias('@app/config/catalog.json'));
            
            //основная логика
            $calc = new CartCalculator($repo);
            $result = $calc->calculate($req);
            
            Yii::$app->response->statusCode = 200;
            return $result;
        } catch (CartException $e) {
            Yii::$app->response->statusCode = 422;
            return [
                'error'   => $e->getMessage(),
                'details' => $e->getDetails(),
            ];
        } catch (\Throwable $e) {
            Yii::error($e->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['error' => 'Internal error'];
        }
    }
}
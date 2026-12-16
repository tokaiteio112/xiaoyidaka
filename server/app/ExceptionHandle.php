<?php
namespace app;

use app\common\support\Api;
use app\common\support\ApiCode;
use app\common\support\ApiException;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

/**
 * 应用异常处理类
 */
class ExceptionHandle extends Handle
{
    /**
     * 不需要记录信息（日志）的异常类列表
     * @var array
     */
    protected $ignoreReport = [
        HttpException::class,
        HttpResponseException::class,
        ModelNotFoundException::class,
        DataNotFoundException::class,
        ValidateException::class,
    ];

    /**
     * 记录异常信息（包括日志或者其它方式记录）
     *
     * @access public
     * @param  Throwable $exception
     * @return void
     */
    public function report(Throwable $exception): void
    {
        // 使用内置的方式记录异常日志
        parent::report($exception);
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @access public
     * @param \think\Request   $request
     * @param Throwable $e
     * @return Response
     */
    public function render($request, Throwable $e): Response
    {
        // 业务异常统一转 JSON
        if ($e instanceof ApiException) {
            return Api::fail($e->getCode(), $e->getMessage());
        }

        // 参数校验异常
        if ($e instanceof ValidateException) {
            return Api::fail(ApiCode::INVALID_PARAM, $e->getMessage());
        }

        // 数据不存在
        if ($e instanceof DataNotFoundException || $e instanceof ModelNotFoundException) {
            return Api::fail(ApiCode::NOT_FOUND);
        }

        // 路由 / HTTP 异常
        if ($e instanceof HttpException) {
            $status = $e->getStatusCode();
            $code = $status === 404 ? ApiCode::NOT_FOUND : ApiCode::INVALID_PARAM;
            return Api::fail($code, $e->getMessage() ?: '请求异常');
        }

        // 其他错误交给系统处理（同时保留 JSON 结构，方便前端调试）
        if ($this->isApiRequest($request)) {
            $msg = app()->isDebug() ? $e->getMessage() : '服务异常';
            return Api::fail(ApiCode::SERVER_ERROR, $msg);
        }

        return parent::render($request, $e);
    }

    protected function isApiRequest($request): bool
    {
        // 多应用模式下 pathinfo 已被剥掉前缀，改用应用名判断
        $appName = (string) app()->http->getName();
        if (in_array($appName, ['api', 'admin'], true)) {
            return true;
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        return str_contains($uri, '/api/') || str_contains($uri, '/admin-api/');
    }
}

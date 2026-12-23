<?php

declare(strict_types=1);

namespace app\middleware;

use app\models\Empresas;
use versaWYS\kernel\GlobalMiddleware;
use versaWYS\kernel\helpers\Functions;
use versaWYS\kernel\Request;
use versaWYS\kernel\Tenant;

/**
 * Validaciones de empresas, comunes a todos los proyectos. Cada producto agrega las suyas en EmpresasMiddleware.
 */
abstract class EmpresasMiddlewareBase extends GlobalMiddleware
{
    public function validateParamsEmpresa(): true|array
    {
        global $request;

        $params = $request->getAllParams();

        $params['nombre'] = Functions::cleanString(Functions::text($params['nombre'] ?? null));
        // Un arreglo llega tal cual a la regla email, que lo rechaza (no como el texto "Array")
        $params['email'] = is_array($params['email'] ?? null)
            ? $params['email']
            : Functions::cleanString(Functions::text($params['email'] ?? null));

        $result = Functions::validateParams($params, [
            'action' => 'required',
            'nombre' => 'required',
            'rut' => 'rut',
            'email' => 'email',
        ]);
        if ($result !== []) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => $result,
                'code' => 422,
            ];
        }

        return true;
    }

    public function validateParamsEditEmpresa(): true|array
    {
        /** @var Request $request */
        global $request;

        $params = $request->getAllParams();
        $params['nombre'] = Functions::cleanString(Functions::text($params['nombre'] ?? null));
        // Un arreglo llega tal cual a la regla email, que lo rechaza (no como el texto "Array")
        $params['email'] = is_array($params['email'] ?? null)
            ? $params['email']
            : Functions::cleanString(Functions::text($params['email'] ?? null));

        $result = Functions::validateParams($params, [
            'id' => 'required|integer',
            'action' => 'required',
            'nombre' => 'required',
            'rut' => 'rut',
            'email' => 'email',
        ]);
        if ($result !== []) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => $result,
                'code' => 422,
            ];
        }

        return true;
    }

    public function validateParamsChangeStatus(): true|array
    {
        /** @var Request $request */
        global $request;

        $params = $request->getAllParams();
        $params['id'] = Functions::cleanString(Functions::text($params['id'] ?? null));

        $result = Functions::validateParams($params, [
            'id' => 'required|integer',
            'estado' => 'int:0-1',
        ]);
        if ($result !== []) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => $result,
                'code' => 422,
            ];
        }

        return true;
    }

    public function validateParamsSaveModuloEmpresaAsociado(): true|array
    {
        /** @var Request $request */
        global $request;

        $params = $request->getAllParams();

        $result = Functions::validateParams($params, [
            'id' => 'required|integer',
            'modulos' => 'required|array',
        ]);
        if ($result !== []) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => $result,
                'code' => 422,
            ];
        }

        return true;
    }

    public function validateSlugEmpresa(string $tokenEmpresa): array|true
    {
        global $request;
        $empresasModel = new Empresas();
        $empresa = $empresasModel->getEmpresaByToken($tokenEmpresa);
        // Un producto puede reconocer otras referencias de la empresa (p. ej. el slug de la tienda)
        $empresa = $empresa ?: $this->empresaPorReferencia($tokenEmpresa);

        if (!$empresa) {
            return [
                'success' => 0,
                'message' => 'Empresa no encontrada',
                'code' => 404,
            ];
        }

        // En el panel, la empresa del enlace tiene que ser la del usuario: sin esto, cambiar el token en la
        // URL daba acceso a los datos de otra empresa. El superadmin entra a todas. En las rutas públicas
        // (la tienda, por ejemplo) no hay usuario cargado y el token basta.
        $usuario = GlobalMiddleware::getLoadedUserData()['user'] ?? null;
        if (is_array($usuario) && ($usuario['role'] ?? '') !== 'superadmin' && (int) $empresa['id'] !== Tenant::id()) {
            return [
                'success' => 0,
                'message' => 'Empresa no encontrada',
                'code' => 404,
            ];
        }

        $request->setParam('id_empresa', $empresa['id']);
        $request->setParam('token_empresa', (string) ($empresa['token_empresa'] ?? ''));
        $request->setParam('store_ref', $tokenEmpresa);

        return true;
    }

    /**
     * Empresa por una referencia distinta de su token (null si no hay). El producto que publica empresas con otra
     * referencia (el slug de su tienda, por ejemplo) la reemplaza.
     *
     * @return array<string, mixed>|null
     */
    protected function empresaPorReferencia(string $referencia): ?array
    {
        return null;
    }
}

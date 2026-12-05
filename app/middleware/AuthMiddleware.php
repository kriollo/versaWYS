<?php

declare(strict_types=1);

namespace app\middleware;

use app\models\Users;
use VersaORM\VersaORMException;
use versaWYS\kernel\GlobalMiddleware;
use versaWYS\kernel\helpers\Functions;
use versaWYS\kernel\Output;
use versaWYS\kernel\Request;
use versaWYS\kernel\Response;
use versaWYS\kernel\SecurityUtils;
use versaWYS\kernel\Session;

/**
 * Class AuthMiddleware.
 *
 * This class represents a middleware for authentication.
 */
class AuthMiddleware extends GlobalMiddleware
{
    /**
     * Validates the parameters for the login request.
     *
     * @return array|true returns an array with error details if the parameters are invalid, or null if the parameters are valid
     */
    public function validateParamsLogin(): true|array
    {
        global $request;

        $params = $request->getAllParams();

        $result = Functions::validateParams($params, [
            'email' => 'required|email',
            'password' => 'required|min:8',
        ]);

        if ($result !== []) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => $result,
                'code' => 422, // Validación parámetros (login mantiene 401 en controlador si credenciales incorrectas)
            ];
        }

        return true;
    }

    /**
     * Redirects the user to the dashboard if a session is active.
     */
    public function redirectIfSession(): void
    {
        global $session, $config;

        if ($session->checkUserSession()) {
            Response::redirect('/' . $config['admin']['custom_url'] . '/dashboard');
            Output::halt();
        }
    }

    /**
     * Validates the number of login attempts and returns an error message if the maximum number of attempts has been exceeded.
     *
     * @return array|null an array with the error message and code if the maximum number of attempts has been exceeded, or null if the validation passes
     */
    public function validateAttemps(): true|array
    {
        global $session, $request;

        $attemps = $session->setAttempts();

        $attemps = $session->setAttemptsSession($attemps, $request->get('email'));

        if (!$session->maximumAttempts($attemps, $request->get('email'))) {
            $attemps = $session->getAttempts($request->get('email'));

            $timestampFuturo = $attemps['time'];
            $tiempoActual = time();
            $diferenciaEnSegundos = $timestampFuturo - $tiempoActual;
            $diferenciaEnMinutos = gmdate('H:i:s', $diferenciaEnSegundos);

            return [
                'success' => 0,
                'message' => 'Ha superado el número máximo de intentos',
                'errors' => [
                    'error' => 'Vuelva a intentarlo en un momento...',
                    'attemps' => 'intentos: ' . $attemps['attempts'],
                    'time' => 'tiempo de espera ' . $diferenciaEnMinutos,
                ],
                'code' => 401,
            ];
        }

        return true;
    }

    /**
     * Check if the email parameter is present and valid in the request.
     *
     * @return array|null returns an array with error details if the email parameter is missing or invalid, or null if the email parameter is present and valid
     */
    public function checkMail(): true|array
    {
        global $request;

        $params = $request->getAllParams();

        $result = Functions::validateParams($params, [
            'email' => 'required|email',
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

    /**
     * Validates the parameters for applying a password reset.
     *
     * @return array|null returns an array with error details if the parameters are invalid, or null if the parameters are valid
     */
    public function validateParamsApplyResetPassword(): true|array
    {
        global $request, $config;

        $params = $request->getAllParams();

        $result = Functions::validateParams($params, [
            'new_password' => 'required',
            'comfirm_new_password' => 'required',
            'tokenReset' => 'required',
            'email' => 'required|email',
        ]);

        if (!hash_equals(
            Functions::text($params['new_password'] ?? null),
            Functions::text($params['comfirm_new_password'] ?? null),
        )) {
            return [
                'success' => 0,
                'message' => 'Los datos enviados no son correctos',
                'errors' => [
                    'error' => 'Las contraseñas no coinciden',
                ],
                'code' => 422,
            ];
        }

        if (!$this->validatePolicyPassword($params['new_password'])) {
            return [
                'success' => 0,
                'message' => 'La contraseña no cumple con las politicas de seguridad',
                'errors' => [
                    'error' => $this->getMessagePolicyPassword(),
                ],
                'code' => 422,
            ];
        }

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

    /** Cuánto vale la contraseña confirmada para las operaciones delicadas */
    public const int CLAVE_CONFIRMADA_SEGUNDOS = 600;

    /**
     * Lo más delicado (consola SQL, importar y exportar la base): pide de nuevo la contraseña de quien está en
     * sesión, válida CLAVE_CONFIRMADA_SEGUNDOS. Quien se apodere de una sesión abierta no llega a la base sin ella.
     * Responde 403 con `requiere_clave` para que la pantalla la pida y reintente con `clave_actual`.
     *
     * @throws VersaORMException si la base no responde al buscar al usuario
     */
    public function confirmarClave(): true|array
    {
        /**
         * @var Session $session
         * @var Request $request
         */
        global $session, $request;

        if ((int) ($session->get('clave_confirmada_hasta') ?? 0) > time()) {
            return true;
        }

        $clave = Functions::text($request->getRawParams()['clave_actual'] ?? null);
        if ($clave === '') {
            return [
                'success' => 0,
                'requiere_clave' => true,
                'message' => 'Confirma tu contraseña para continuar',
                'code' => 403,
            ];
        }

        // Los intentos cuentan como los del login: adivinar la clave aquí tampoco es gratis
        $idUser = (int) $session->get('id_user');
        $limite = SecurityUtils::checkRateLimit('confirmar-clave:' . $idUser, 'login');
        if ($limite !== true) {
            return $limite;
        }

        $user = (new Users())->findWithCompany($idUser);
        if ($user === [] || !Functions::verifyHash($clave, (string) ($user['password'] ?? ''))) {
            return [
                'success' => 0,
                'requiere_clave' => true,
                'message' => 'La contraseña no es correcta',
                'code' => 403,
            ];
        }

        $session->set('clave_confirmada_hasta', time() + self::CLAVE_CONFIRMADA_SEGUNDOS);

        return true;
    }
}

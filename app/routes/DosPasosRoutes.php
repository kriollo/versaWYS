<?php

declare(strict_types=1);

namespace app\routes;

use app\controllers\DashBoardController;
use versaWYS\kernel\DosPasos;

// Verificación en dos pasos: ingreso con código, perfil y rescate del administrador (del kernel)
DosPasos::rutas(DashBoardController::class);

<?php

declare(strict_types=1);

namespace app\models;

/**
 * Empresas: lo común está en EmpresasBase. Aquí, lo propio de este producto.
 */
class Empresas extends EmpresasBase
{
    public function updateLogo($idempresa, $path): void
    {
        $empresaBean = $this->load($this->table, $idempresa);
        $empresaBean->logo = $path;
        $empresaBean->store();
    }
}

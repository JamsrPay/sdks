<?php

declare(strict_types=1);

namespace JamsrPay\Gateway;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;

    public function installStep1(): void
    {
        $db = $this->db();
        $db->insert('xf_payment_provider', [
            'provider_id' => 'jamsrpay',
            'provider_class' => 'JamsrPay\\Gateway:JamsrPay',
            'addon_id' => 'JamsrPay/Gateway',
        ], true);
    }

    public function uninstallStep1(): void
    {
        $this->db()->delete('xf_payment_provider', 'provider_id = ?', 'jamsrpay');
    }
}

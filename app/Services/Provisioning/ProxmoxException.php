<?php

namespace App\Services\Provisioning;

/** Proxmox VE could not be reached, or refused a request. */
class ProxmoxException extends ProvisioningException {}

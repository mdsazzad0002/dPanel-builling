<?php

namespace App\Services\Provisioning;

use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Makes and changes the account or machine behind a service, on the kind of
 * server it lives on. Only App\Services\Provisioning\ServiceManager calls it,
 * one change at a time for each service.
 *
 * @throws ProvisioningException when the server did not do it
 */
interface Provisioner
{
    /**
     * Makes the account or machine of a new service. Called again after a
     * failure or a timeout, it carries on: it never makes a second one.
     *
     * @return int|null the user ID on the panel, when it has one
     */
    public function provision(Service $service): ?int;

    /** Gives the service the resources of another package on the same server. */
    public function changePackage(Service $service, string $package): void;

    public function suspend(Service $service): void;

    /**
     * Opens a suspended service, or a terminated one that still exists.
     *
     * @return int|null the user ID on the panel, when it says
     */
    public function unsuspend(Service $service): ?int;

    /** @return CarbonImmutable|null until when it can still be restored; null when it is gone */
    public function terminate(Service $service): ?CarbonImmutable;

    /** The panel account of an active service gets the name and email of another customer. */
    public function changeOwner(Service $service, User $to): void;

    /** A link that logs the customer in to the panel of the service. */
    public function loginUrl(Service $service): string;
}

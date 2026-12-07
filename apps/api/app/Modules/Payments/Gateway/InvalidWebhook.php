<?php

namespace App\Modules\Payments\Gateway;

/** A callback that is not authentic (signature, time) or cannot be read. It changes nothing. */
class InvalidWebhook extends GatewayException {}

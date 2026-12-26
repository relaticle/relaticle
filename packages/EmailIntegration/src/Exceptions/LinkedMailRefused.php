<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Exceptions;

use RuntimeException;

/** Carries a sentence for the person: the feature that holds a link to the email refused the change. */
final class LinkedMailRefused extends RuntimeException {}

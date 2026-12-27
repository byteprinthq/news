<?php

declare(strict_types=1);

namespace News;

use RuntimeException;

/** Something that is not asked, or that gave no good answer. The message is one of our own words. */
final class Refused extends RuntimeException {}

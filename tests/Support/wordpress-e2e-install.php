<?php

declare(strict_types=1);

// Loaded only by bin/e2e-wordpress.php after it validates its disposable CI environment: lets wp-load.php run on a
// site whose tables do not exist yet.
define('WP_INSTALLING', true);

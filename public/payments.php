<?php
declare(strict_types=1);

/*
 * Compatibility route for the retired duplicate finance page.
 * The canonical, access-controlled financial center is /admin/payments.
 */
header('Location: /admin/payments', true, 302);
exit;

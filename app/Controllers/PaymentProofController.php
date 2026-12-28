<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Http;

/**
 * Serves uploaded payment screenshots to the parties who are allowed to see
 * them: the admin team, and the customer who owns the order.
 *
 * Proofs live under public/uploads/payments/, which the web server denies
 * directly (see .htaccess) — a receipt usually shows the store's account
 * number, so it must never be readable from a guessed or forwarded URL.
 */
final class PaymentProofController extends BaseController
{
    public function show(string $id): void
    {
        $orderId = (int) $id;
        $order   = $orderId > 0
            ? Database::fetch('SELECT id, customer_id, payment_screenshot FROM orders WHERE id = ?', [$orderId])
            : null;

        // Unknown ids, other customers' orders and orders without a proof are
        // all indistinguishable 404s so nothing can be enumerated.
        if ($order === null || !$this->mayView($order)) {
            throw new Http(404, 'That payment proof could not be found.');
        }

        $path = $this->resolvePath((string) ($order['payment_screenshot'] ?? ''));
        if ($path === null) {
            throw new Http(404, 'That payment proof could not be found.');
        }

        $this->stream($path);
    }

    private function mayView(array $order): bool
    {
        if (!empty($_SESSION['admin_id'])) {
            return true;
        }

        $customerId = (int) ($_SESSION['customer_id'] ?? 0);

        return $customerId > 0 && $customerId === (int) ($order['customer_id'] ?? 0);
    }

    /** Only a plain file name inside uploads/payments/ is acceptable. */
    private function resolvePath(string $stored): ?string
    {
        if ($stored === '' || !preg_match('#^/uploads/payments/[A-Za-z0-9._-]+$#', $stored)) {
            return null;
        }

        $dir  = public_path('uploads/payments');
        $file = $dir . '/' . basename($stored);
        $real = realpath($file);

        if ($real === false || !is_file($real) || dirname($real) !== realpath($dir)) {
            return null;
        }

        return $real;
    }

    private function stream(string $file): void
    {
        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'png'         => 'image/png',
            'webp'        => 'image/webp',
            'pdf'         => 'application/pdf',
            default       => 'image/jpeg',
        };

        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . (string) filesize($file));
            header('Content-Disposition: inline; filename="' . basename($file) . '"');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, nofollow, noarchive');
            header('Cache-Control: private, no-store, max-age=0');
        }

        readfile($file);
    }
}

<?php
/**
 * CRUST FOOD - Constants & Helpers
 */

// Brand colors (for reference / inline use)
define('COLOR_PRIMARY',   '#F5C400'); // yellow
define('COLOR_DARK',      '#111111');
define('COLOR_DARK_GRAY', '#292929');
define('COLOR_LIGHT_GRAY','#F5F5F5');
define('COLOR_WHITE',     '#FFFFFF');

// Order statuses
define('ORDER_STATUSES', [
    'pending', 'accepted', 'confirmed', 'preparing', 'ready',
    'served', 'out_for_delivery', 'completed', 'delivered', 'cancelled'
]);

define('ORDER_STATUS_LABELS', [
    'pending'          => 'Pending',
    'accepted'         => 'Accepted',
    'confirmed'        => 'Confirmed',
    'preparing'        => 'Preparing',
    'ready'            => 'Ready',
    'served'            => 'Served',
    'out_for_delivery' => 'Out for Delivery',
    'completed'        => 'Completed',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
]);

define('ORDER_STATUS_COLORS', [
    'pending'          => 'secondary',
    'accepted'         => 'info',
    'confirmed'        => 'info',
    'preparing'        => 'warning',
    'ready'            => 'primary',
    'served'           => 'success',
    'out_for_delivery' => 'info',
    'completed'        => 'success',
    'delivered'        => 'success',
    'cancelled'        => 'danger',
]);

function order_status_label(string $status, ?string $orderType = null): string
{
    if ($status === 'ready' && $orderType === 'delivery') {
        return 'Ready for Delivery';
    }
    if ($status === 'completed' && $orderType === 'delivery') {
        return 'Delivered';
    }
    return ORDER_STATUS_LABELS[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

define('ORDER_TYPE_LABELS', [
    'dine_in'  => 'Dine-In',
    'takeaway' => 'Takeaway',
    'delivery' => 'Delivery',
]);

define('PAYMENT_METHODS', [
    'cash', 'card', 'bank_transfer', 'jazzcash', 'easypaisa'
]);

define('PAYMENT_METHOD_LABELS', [
    'cash'         => 'Cash',
    'card'         => 'Debit/Credit Card',
    'bank_transfer'=> 'Bank Transfer',
    'jazzcash'     => 'JazzCash',
    'easypaisa'    => 'EasyPaisa',
]);

define('PAYMENT_STATUS_LABELS', [
    'paid'     => 'Paid',
    'failed'   => 'Failed',
    'refunded' => 'Refunded',
]);

define('PURCHASE_PAYMENT_STATUS_LABELS', [
    'paid'    => 'Paid',
    'partial' => 'Partially Paid',
    'unpaid'  => 'Unpaid',
]);

define('PURCHASE_PAYMENT_STATUS_COLORS', [
    'paid'    => 'success',
    'partial' => 'warning',
    'unpaid'  => 'danger',
]);

define('TABLE_STATUSES', ['available', 'occupied', 'reserved', 'cleaning']);

define('TABLE_STATUS_LABELS', [
    'available' => 'Available',
    'occupied'  => 'Occupied',
    'reserved'  => 'Reserved',
    'cleaning'  => 'Cleaning',
]);

define('DELIVERY_STATUSES', [
    'waiting', 'assigned', 'picked_up', 'on_the_way', 'delivered', 'failed'
]);

define('DELIVERY_STATUS_LABELS', [
    'waiting'    => 'Waiting for Assignment',
    'assigned'   => 'Assigned',
    'picked_up'  => 'Picked Up',
    'on_the_way' => 'On the Way',
    'delivered'  => 'Delivered',
    'failed'     => 'Failed',
]);

define('INVENTORY_UNITS', ['kg', 'grams', 'liters', 'ml', 'pieces', 'packets', 'bags', 'dozen']);

define('EMPLOYEE_ROLES', [
    'Manager', 'Cashier', 'Chef', 'Kitchen Staff', 'Delivery Rider', 'Other Staff'
]);

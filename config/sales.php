<?php

return [
    'first_payment_rate_basis_points' => (int) env('BOOKRESA_SALES_FIRST_PAYMENT_RATE_BASIS_POINTS', 2500),
    'renewal_rate_basis_points' => (int) env('BOOKRESA_SALES_RENEWAL_RATE_BASIS_POINTS', 1000),
    'renewal_limit' => 6,
    'renewal_window_months' => 6,
    'attribution_window_days' => (int) env('BOOKRESA_SALES_ATTRIBUTION_WINDOW_DAYS', 14),
];

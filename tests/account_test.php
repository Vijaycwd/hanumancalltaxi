<?php

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'account.php';

$validMobiles = array('+919876543210', '+14155552671', '+447911123456');
foreach ($validMobiles as $mobile) {
    if (!hctValidMobile($mobile)) {
        throw new RuntimeException('Expected an E.164 mobile number to be valid: ' . $mobile);
    }
}

$invalidMobiles = array('9876543210', '+0123456789', '+91987654321012345', '++919876543210');
foreach ($invalidMobiles as $mobile) {
    if (hctValidMobile($mobile)) {
        throw new RuntimeException('Expected an invalid mobile number to be rejected: ' . $mobile);
    }
}

if (!preg_match('/^HCT-[0-9]{8}-[A-F0-9]{8}$/', hctBookingId())) {
    throw new RuntimeException('Booking IDs must include the HCT prefix, UTC date and random reference.');
}

$allowedTransitions = array(
    array('pending', 'confirmed'),
    array('pending', 'in_progress'),
    array('pending', 'cancelled'),
    array('confirmed', 'in_progress'),
    array('confirmed', 'cancelled'),
    array('in_progress', 'completed'),
    array('confirmed', 'confirmed')
);
foreach ($allowedTransitions as $transition) {
    if (!hctBookingStatusTransitionAllowed($transition[0], $transition[1])) {
        throw new RuntimeException('Expected booking transition to be allowed: ' . implode(' -> ', $transition));
    }
}

$disallowedTransitions = array(
    array('in_progress', 'cancelled'),
    array('completed', 'in_progress'),
    array('cancelled', 'confirmed'),
    array('pending', 'completed')
);
foreach ($disallowedTransitions as $transition) {
    if (hctBookingStatusTransitionAllowed($transition[0], $transition[1])) {
        throw new RuntimeException('Expected booking transition to be rejected: ' . implode(' -> ', $transition));
    }
}

$password = 'example-password-8';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
if (!is_string($passwordHash) || !password_verify($password, $passwordHash) || password_verify('wrong-password', $passwordHash)) {
    throw new RuntimeException('Account passwords must be verifiable without storing them in plaintext.');
}

echo (count($validMobiles) + count($invalidMobiles) + count($allowedTransitions) + count($disallowedTransitions) + 2) . " account validation tests passed.\n";

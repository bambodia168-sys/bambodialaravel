@props(['order', 'paymentOpen' => false, 'hasAttempts' => false])

@php
  $verifiedSettlement = in_array($order->status, ['completed', 'refunded'], true)
      && $order->total !== '0.00'
      ? ($order->paid_attempt_exists ?? $order->paidAttempt()->exists()) : false;
  [$state, $label] = match (true) {
      in_array($order->status, ['completed', 'refunded'], true) && $order->total !== '0.00' && !$verifiedSettlement => ['pending', 'Verification required'],
      $order->status === 'refunded' => ['refunded', 'Refunded'],
      $order->status === 'cancelled' => ['cancelled', 'Cancelled'],
      $order->status === 'completed' && $order->total === '0.00' => ['free', 'No payment required'],
      $order->status === 'completed' => ['paid', 'Paid'],
      $paymentOpen => ['pending', 'Pending'],
      $hasAttempts => ['unpaid', 'Unpaid'],
      default => ['awaiting', 'Awaiting Payment'],
  };
@endphp

<span class="order-payment-stamp" data-payment-stamp="{{ $state }}">{{ $label }}</span>

<section id="jamsrpay-payment-return" class="card">
  <div class="card-block">
    {if $jamsrpay_status === 'paid'}
      <p>{l s='Thank you! Your JamsrPay cryptocurrency payment for order %s has been confirmed.' sprintf=[$jamsrpay_reference] mod='jamsrpay'}</p>
    {else}
      <p>{l s='Your order %s has been received and is awaiting blockchain payment confirmation from JamsrPay.' sprintf=[$jamsrpay_reference] mod='jamsrpay'}</p>
    {/if}
  </div>
</section>

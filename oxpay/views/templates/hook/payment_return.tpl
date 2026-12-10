<section class="oxpay-payment-return card card-block">
  <p>
    <strong>{l s='Thank you for choosing OxPay Crypto Checkout!' mod='oxpay'}</strong>
  </p>
  <p>
    {l s='Order Reference:' mod='oxpay'} <strong>{$oxpay_order_reference|escape:'html':'UTF-8'}</strong>
  </p>
  {if $oxpay_invoice_code}
  <p>
    {l s='OxPay Invoice:' mod='oxpay'} <code>{$oxpay_invoice_code|escape:'html':'UTF-8'}</code>
  </p>
  {/if}
  <p>
    {l s='Payment Status:' mod='oxpay'} <strong>{$oxpay_status|escape:'html':'UTF-8'}</strong>
  </p>
  {if $oxpay_tx_hash}
  <p>
    {l s='Transaction Hash:' mod='oxpay'} <code>{$oxpay_tx_hash|escape:'html':'UTF-8'}</code>
  </p>
  {/if}
</section>

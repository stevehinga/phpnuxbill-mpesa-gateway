{include file="sections/header.tpl"}

<form class="form-horizontal" method="post" role="form" action="{$_url}paymentgateway/mpesa">
  <div class="panel panel-primary panel-hovered panel-stacked mb30">
    <div class="panel-heading">
      <div class="panel-title">MPesa Daraja Settings</div>
    </div>
    <div class="panel-body">

      <div class="form-group">
        <label class="col-md-2 control-label">Consumer Key</label>
        <div class="col-md-6">
          <input type="text" class="form-control" name="consumer_key" value="{$_c['mpesa_consumer_key']}" required>
        </div>
      </div>

      <div class="form-group">
        <label class="col-md-2 control-label">Consumer Secret</label>
        <div class="col-md-6">
          <input type="text" class="form-control" name="consumer_secret" value="{$_c['mpesa_consumer_secret']}" required>
        </div>
      </div>

      <div class="form-group">
        <label class="col-md-2 control-label">Business Shortcode</label>
        <div class="col-md-6">
          <input type="text" class="form-control" name="shortcode" value="{$_c['mpesa_shortcode']}" required>
        </div>
      </div>

      <div class="form-group">
        <label class="col-md-2 control-label">Passkey</label>
        <div class="col-md-6">
          <input type="text" class="form-control" name="passkey" value="{$_c['mpesa_passkey']}" required>
        </div>
      </div>

      <div class="form-group">
        <label class="col-md-2 control-label">Environment</label>
        <div class="col-md-6">
          <select class="form-control" name="environment">
            <option value="sandbox" {if $_c['mpesa_environment']=="sandbox"}selected{/if}>Sandbox</option>
            <option value="production" {if $_c['mpesa_environment']=="production"}selected{/if}>Production</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="col-md-2 control-label">Callback URL</label>
        <div class="col-md-6">
          <input type="text" class="form-control" id="callback_url" name="callback_url" value="{$_c['mpesa_callback_url']}" readonly>
          <small class="text-muted">Use this URL in your Safaricom Daraja App settings</small>
        </div>
      </div>

      <div class="form-group">
        <div class="col-lg-offset-2 col-lg-10">
          <button class="btn btn-primary" type="submit">Save Changes</button>
        </div>
      </div>

      <pre>/ip hotspot walled-garden
add dst-host=safaricom.co.ke
add dst-host=*.safaricom.co.ke</pre>
    </div>
  </div>
</form>

<script>
document.getElementById('callback_url').value =
  "https://" + window.location.host + "/index.php?_route=callback/mpesa";
</script>

{include file="sections/footer.tpl"}

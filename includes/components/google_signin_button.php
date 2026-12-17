<?php
$googleClientId = authConfigValue('GOOGLE_CLIENT_ID');
$googleBtnText  = $googleBtnText ?? 'signin_with';
?>

<?php if ($googleClientId !== ''): ?>
    <div class="d-flex align-items-center gap-2 my-3 text-muted small">
        <hr class="flex-grow-1 my-0 opacity-25">
        <span>atau</span>
        <hr class="flex-grow-1 my-0 opacity-25">
    </div>

    <form id="googleSignInForm" method="POST" action="<?= e(base_url('auth/google_login.php')) ?>" class="d-none">
        <?= csrfInput() ?>
        <input type="hidden" name="credential" id="googleCredentialInput" value="">
    </form>

    <div id="googleBtnWrap" class="d-flex justify-content-center"></div>

    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <script>
    window.addEventListener('load', function () {
        var wrap = document.getElementById('googleBtnWrap');
        if (!wrap || !window.google || !window.google.accounts || !window.google.accounts.id) {
            return;
        }
        window.google.accounts.id.initialize({
            client_id: <?= json_encode($googleClientId) ?>,
            callback: function (response) {
                if (!response || !response.credential) return;
                document.getElementById('googleCredentialInput').value = response.credential;
                document.getElementById('googleSignInForm').submit();
            }
        });
        function renderGoogleBtn() {
            wrap.innerHTML = '';
            var targetWidth = Math.floor(wrap.getBoundingClientRect().width || wrap.offsetWidth || 320);
            window.google.accounts.id.renderButton(wrap, {
                theme: 'outline',
                size: 'large',
                shape: 'pill',
                text: <?= json_encode($googleBtnText) ?>,
                locale: 'id',
                width: Math.max(200, Math.min(400, targetWidth))
            });
        }
        renderGoogleBtn();
    });
    </script>
<?php endif; ?>

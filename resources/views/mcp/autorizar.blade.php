<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Autorizar acceso a {{ Empresa() }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: clamp(1rem, 4vw, 3rem);
            background: #f4f5f1;
            color: #1e2622;
            font: 1rem/1.5 system-ui, sans-serif;
        }
        main {
            width: min(100%, 30rem);
            padding: clamp(1.25rem, 5vw, 2.75rem);
            border: 1px solid #dce2dc;
            border-radius: 1.5rem;
            background: #fff;
            box-shadow: 0 16px 48px #152f2110;
        }
        h1 { margin: 0 0 .75rem; font-size: clamp(1.65rem, 5vw, 2.2rem); line-height: 1.15; letter-spacing: -.035em; }
        .intro { margin: 0 0 1.75rem; color: #526058; }
        label { display: block; margin: 1rem 0 .35rem; font-size: .9rem; font-weight: 650; }
        input:not([type="hidden"]) {
            display: block;
            width: 100%;
            min-height: 3rem;
            padding: .65rem .85rem;
            border: 1px solid #a6b2aa;
            border-radius: .7rem;
            background: #fff;
            color: inherit;
            font: inherit;
        }
        :focus-visible { outline: 2px solid #16724c; outline-offset: 2px; }
        .password-field { position: relative; }
        .password-field input { padding-inline-end: 3.1rem; }
        .password-toggle {
            position: absolute;
            inset-inline-end: .3rem;
            top: 50%;
            width: 2.5rem;
            height: 2.5rem;
            transform: translateY(-50%);
            border: 0;
            border-radius: .45rem;
            background: transparent;
            color: #44544b;
            line-height: 0;
        }
        .password-toggle:hover { background: #edf1ed; }
        .password-toggle[aria-pressed="false"] .eye-slash { display: none; }
        .help { display: block; margin-top: .65rem; color: #526058; font-size: .85rem; }
        .help a { color: #165b3e; text-underline-offset: .15em; }
        .actions { display: grid; gap: .5rem; margin-top: 1.5rem; }
        button { font: inherit; cursor: pointer; }
        .actions button { min-height: 3rem; padding: .65rem 1rem; border: 1px solid transparent; border-radius: .7rem; font-weight: 650; }
        .authorize { background: #1c523b; color: #fff; }
        .authorize:hover { background: #143e2c; }
        .cancel { background: transparent; color: #37453c; }
        .cancel:hover { background: #eef1ed; }
        [role="alert"] {
            padding: .7rem .85rem;
            border: 1px solid #e9c6c1;
            border-radius: .7rem;
            background: #fff4f2;
            color: #8c2520;
        }
    </style>
</head>
<body>
    <main>
        <h1>Conectar {{ Empresa() }} con ChatGPT</h1>
        <p class="intro">Autoriza a ChatGPT a consultar datos de {{ Empresa() }}. El acceso es de solo lectura.</p>
        @isset($mensaje)
            <p role="alert">{{ $mensaje }}</p>
        @endisset
        <form method="POST" action="{{ route('mcp.autorizar') }}">
            @csrf
            <input type="hidden" name="solicitud" value="{{ $solicitud }}">
            <label for="mail">Correo</label>
            <input id="mail" name="mail" type="email" autocomplete="username" maxlength="50" required>
            <label for="password">Contraseña</label>
            <div class="password-field">
                <input id="password" name="password" type="password" autocomplete="current-password"
                       aria-describedby="ayuda-password" required>
                <button id="mostrar-password" type="button" class="password-toggle"
                        aria-label="Mostrar contraseña" aria-controls="password" aria-pressed="false" hidden>
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/>
                        <circle cx="12" cy="12" r="2.5"/>
                        <path class="eye-slash" d="m4 4 16 16"/>
                    </svg>
                </button>
            </div>
            <small id="ayuda-password" class="help">Si tienes una contraseña temporal, úsala para restablecer tu contraseña en el <a href="{{ url('/') }}">portal de Constructora</a>.</small>
            <div class="actions">
                <button class="authorize" name="decision" value="autorizar" type="submit">Autorizar acceso</button>
                <button class="cancel" name="decision" value="cancelar" type="submit" formnovalidate>Cancelar</button>
            </div>
        </form>
    </main>
    <script>
        const password = document.getElementById('password');
        const mostrarPassword = document.getElementById('mostrar-password');

        mostrarPassword.addEventListener('click', function () {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            mostrarPassword.setAttribute('aria-pressed', String(visible));
        });
        mostrarPassword.hidden = false;
    </script>
</body>
</html>

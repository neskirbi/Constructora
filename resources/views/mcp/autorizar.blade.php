<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Autorizar acceso a {{ Empresa() }}</title>
    <style>
        body { margin: 0; background: #f4f6f9; color: #172333; font: 1rem/1.5 system-ui, sans-serif; }
        main { max-width: 30rem; margin: 8vh auto; padding: 1.75rem; border: 1px solid #d9e0e8; border-radius: .75rem; background: white; }
        h1 { margin-top: 0; font-size: 1.5rem; }
        label, input { display: block; }
        label { margin-top: 1rem; font-weight: 600; }
        input { box-sizing: border-box; width: 100%; padding: .6rem; border: 1px solid #8090a0; border-radius: .3rem; font: inherit; }
        section { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
        button { padding: .65rem .9rem; font: inherit; border: 1px solid #235ba0; border-radius: .3rem; cursor: pointer; }
        button[value="autorizar"] { background: #235ba0; color: white; }
        [role="alert"] { color: #a22323; }
        @media (max-width: 36rem) { main { margin: 1rem; } }
    </style>
</head>
<body>
    <main>
        <h1>Conectar {{ Empresa() }} con ChatGPT</h1>
        <p>Al autorizar, ChatGPT podrá consultar datos de Constructora a través del servidor MCP.</p>
        @isset($mensaje)
            <p role="alert">{{ $mensaje }}</p>
        @endisset
        <form method="POST" action="{{ route('mcp.autorizar') }}">
            @csrf
            <input type="hidden" name="solicitud" value="{{ $solicitud }}">
            <label for="mail">Correo</label>
            <input id="mail" name="mail" type="email" autocomplete="username" maxlength="50" required>
            <label for="password">Contraseña</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <label for="nueva">Contraseña nueva</label>
            <input id="nueva" name="nueva" type="password" autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="ayuda-nueva">
            <small id="ayuda-nueva">Llena este campo si tu cuenta es exclusiva de IA y estás usando una contraseña temporal. Si tu cuenta es de administración, completa el cambio de contraseña temporal en Constructora.</small>
            <section aria-label="Acciones">
                <button name="decision" value="autorizar" type="submit">Autorizar acceso</button>
                <button name="decision" value="cancelar" type="submit" formnovalidate>Cancelar</button>
            </section>
        </form>
    </main>
</body>
</html>

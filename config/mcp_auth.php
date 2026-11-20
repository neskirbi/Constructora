<?php

return [
    'client_id' => env('MCP_OAUTH_CLIENT_ID', 'https://chatgpt.com/oauth/client.json'),
    'redirect_uri' => env('MCP_OAUTH_REDIRECT_URI', 'https://chatgpt.com/connector_platform_oauth_redirect'),
];

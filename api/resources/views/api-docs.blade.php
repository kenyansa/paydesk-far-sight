<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PayDesk API docs</title>
    <link rel="stylesheet" href="/api/docs-assets/swagger-ui.css">
    <style>
        body { margin: 0; background: #fff; }
        .swagger-ui .topbar { display: none; }
        .swagger-ui .info .title { color: #0B1F3A; }
    </style>
</head>
<body>
    <div id="swagger-ui"></div>
    <script src="/api/docs-assets/swagger-ui-bundle.js"></script>
    <script>
        window.ui = SwaggerUIBundle({
            url: '{{ $specUrl }}',
            dom_id: '#swagger-ui',
            deepLinking: true,
            persistAuthorization: true,
            displayRequestDuration: true,
            tryItOutEnabled: false,
        });
    </script>
</body>
</html>

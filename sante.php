<?php
// 2026-12-01 (propriétaire : « être prévenu quand le site devient lent ») — page minuscule testée toutes les 20 s par la ligne
// directe (serveur-direct/direct.js) : si PHP met longtemps à la servir, c'est que toutes les places sont prises (trop de monde).
// Ne lit rien, n'écrit rien.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo 'ok';

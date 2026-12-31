<?php
declare(strict_types=1);

// Modul A: veřejná stránka hlavního webu služby „Bezpečnost a ochrana dat“.

if ($METHOD === 'GET' && $PATH === '/pristupnost') {
    render('ext/pristupnost/page', ['title' => 'Přístupnost']);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/stav') {
    render('ext/stav/page', ['title' => 'Stav služby']);
    exit;
}
// security.txt (RFC 9116): kam hlásit bezpečnostní problém.
if ($METHOD === 'GET' && $PATH === '/.well-known/security.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo security_txt();
    exit;
}
if ($METHOD === 'GET' && $PATH === '/bezpecnost/protokol') {
    render('ext/moda/protokol', ['title' => 'Protokol o zkoušce zabezpečení']);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/bezpecnost') {
    render('ext/moda/security', ['title' => 'Bezpečnost a ochrana dat', 's' => moda_security_facts()]);
    exit;
}

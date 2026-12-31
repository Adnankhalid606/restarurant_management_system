<?php

require_once "auth.php";

function requireRole($allowedRoles)
{
    if (!in_array($_SESSION["role"], $allowedRoles, true)) {
        http_response_code(403);
        die("Access denied.");
    }
}
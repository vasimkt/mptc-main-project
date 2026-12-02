<?php http_response_code(403); exit('Forbidden'); ?>
{
    "events": [
        {
            "time": "2026-12-03T01:51:09+05:30",
            "ip": "::1",
            "event": "LOGIN_SUCCESS",
            "actor": "PAR_24BME012",
            "details": "Successful parent sign-in."
        },
        {
            "time": "2026-12-03T01:46:59+05:30",
            "ip": "::1",
            "event": "LOGIN_SUCCESS",
            "actor": "TCH_CE01",
            "details": "Successful teacher sign-in."
        },
        {
            "time": "2026-12-03T01:41:00+05:30",
            "ip": "::1",
            "event": "LOGIN_SUCCESS",
            "actor": "admin",
            "details": "Successful admin sign-in."
        },
        {
            "time": "2026-12-03T01:40:52+05:30",
            "ip": "::1",
            "event": "LOGIN_FAILED",
            "actor": "Username admin",
            "details": "Failed admin login attempt (1\/5)."
        },
        {
            "time": "2026-12-03T01:39:26+05:30",
            "ip": "::1",
            "event": "LOGIN_SUCCESS",
            "actor": "24CE001",
            "details": "Successful student sign-in."
        },
        {
            "time": "2026-12-03T01:39:19+05:30",
            "ip": "::1",
            "event": "LOGIN_FAILED",
            "actor": "24CE001",
            "details": "Failed student login attempt (1\/5)."
        }
    ]
}
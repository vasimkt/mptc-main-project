<?php http_response_code(403); exit('Forbidden'); ?>
{
    "events": [
        {
            "time": "2026-12-06T00:20:33+05:30",
            "ip": "127.0.0.1",
            "event": "FACULTY_DELETED",
            "actor": "CT01",
            "details": "Deleted faculty ZZ_AUDIT99."
        },
        {
            "time": "2026-12-06T00:20:33+05:30",
            "ip": "127.0.0.1",
            "event": "FACULTY_SAVED",
            "actor": "CT01",
            "details": "Saved faculty ZZ_AUDIT99 (Audit Temp Faculty, Teacher, CT)."
        },
        {
            "time": "2026-12-06T00:20:33+05:30",
            "ip": "127.0.0.1",
            "event": "LOGIN_SUCCESS",
            "actor": "2401130167",
            "details": "Successful student sign-in."
        },
        {
            "time": "2026-12-06T00:20:33+05:30",
            "ip": "127.0.0.1",
            "event": "LOGIN_FAILED",
            "actor": "__AUDIT_NONEXISTENT__",
            "details": "Failed student login attempt (1\/5)."
        }
    ]
}
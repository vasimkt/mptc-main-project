<?php http_response_code(403); exit('Forbidden'); ?>
{
    "admins": [
        {
            "id": "adm-1",
            "username": "admin",
            "name": "College Administrator",
            "role_title": "System & Academic Admin",
            "password_hash": "$2y$12$yUUCMS4VkXc.Jkpk8.D0we\/K4aqS.33s57Wb6eVk3evu8oylXLk8.",
            "must_change_password": true,
            "active": true,
            "created_at": "2026-12-03T01:36:22+05:30"
        }
    ],
    "students": [
        {
            "id": "stu-1",
            "reg_no": "24CE001",
            "name": "Aravind K",
            "department": "CE",
            "semester": "Semester 4",
            "email": "aravind.24ce001@mptc.local",
            "password_hash": "$2y$12$XINK5U6tnZQ7qJwyrR8xcu3UUwMCgc0ktgCFUz16ex4ikLV2iM8Jq",
            "active": true,
            "created_at": "2026-12-03T01:36:22+05:30"
        },
        {
            "id": "stu-2",
            "reg_no": "24BME012",
            "name": "Sneha M",
            "department": "BME",
            "semester": "Semester 4",
            "email": "sneha.24bme012@mptc.local",
            "password_hash": "$2y$12$7CrRO5mUOhkus9oMMcHl2ewv1HPUxJCs3djgVGRARGV3MS0bPbKdW",
            "active": true,
            "created_at": "2026-12-03T01:36:22+05:30"
        },
        {
            "id": "stu-3",
            "reg_no": "24ELE007",
            "name": "Rahul P",
            "department": "ELE",
            "semester": "Semester 2",
            "email": "rahul.24ele007@mptc.local",
            "password_hash": "$2y$12$aUhCnZK.oUsyXLGPnsAa\/uaIWcHLJHAHThBw8VpqDwumktwG2m6iS",
            "active": true,
            "created_at": "2026-12-03T01:36:22+05:30"
        },
        {
            "id": "stu-4cf0f97a",
            "reg_no": "0001",
            "name": "vasim",
            "department": "BME",
            "semester": "Semester 6",
            "email": "0001@mptc.local",
            "password_hash": "$2y$12$9640DINYj7dusZzjT3xmU.ikiDbD\/GtSaHhfEZ0s9dQOC.vDJpC\/u",
            "active": true,
            "created_at": "2026-12-03T18:48:27+05:30"
        }
    ],
    "teachers": [
        {
            "id": "tch-1",
            "staff_id": "TCH_CE01",
            "name": "Meera Nair",
            "department": "CE",
            "designation": "Lecturer in Computer Engineering",
            "subjects": [
                "4131",
                "4134",
                "4135"
            ],
            "password_hash": "$2y$12$WoPdFQMSw5gllndGuygGweL6BDCj.C34VPgr1KdLkTGMEnaCpiZl6",
            "active": true,
            "created_at": "2026-12-03T01:46:43+05:30"
        },
        {
            "id": "tch-2",
            "staff_id": "TCH_BME01",
            "name": "Rajesh Menon",
            "department": "BME",
            "designation": "Lecturer in Biomedical Engineering",
            "subjects": [
                "4141",
                "4143",
                "4145"
            ],
            "password_hash": "$2y$12$hsji5q1p6S50nPkmMm\/..ume7.RIaGQw5EPCBk6aSmCDQP5wj773K",
            "active": true,
            "created_at": "2026-12-03T01:46:43+05:30"
        },
        {
            "id": "tch-3",
            "staff_id": "TCH_ELE01",
            "name": "Deepa S",
            "department": "ELE",
            "designation": "Lecturer in Electronics Engineering",
            "subjects": [
                "2101",
                "2102",
                "2105"
            ],
            "password_hash": "$2y$12$WkUpwEDc3WJ\/oyQHmXde4O94FpQddqCakNSM91slA\/2ijI2T7MXG2",
            "active": true,
            "created_at": "2026-12-03T01:46:43+05:30"
        }
    ],
    "parents": [
        {
            "id": "par-1",
            "parent_id": "PAR_24CE001",
            "name": "Suresh K",
            "phone": "9847001122",
            "linked_students": [
                "24CE001"
            ],
            "password_hash": "$2y$12$vdY.\/aNkESzAQ\/daanU0numrMzYRPQUUA5xiOIjjM8OepJNSSLxiW",
            "active": true,
            "created_at": "2026-12-03T01:46:44+05:30"
        },
        {
            "id": "par-2",
            "parent_id": "PAR_24BME012",
            "name": "Latha M",
            "phone": "9847003344",
            "linked_students": [
                "24BME012"
            ],
            "password_hash": "$2y$12$\/Pk..1lHgehCq3KbareJBelypEdeMq5TkFtSzXtTJmkUfj9p1rUhq",
            "active": true,
            "created_at": "2026-12-03T01:46:44+05:30"
        },
        {
            "id": "par-3",
            "parent_id": "PAR_24ELE007",
            "name": "Prakash P",
            "phone": "9847005566",
            "linked_students": [
                "24ELE007"
            ],
            "password_hash": "$2y$12$tz6a7dMlXS5pJWcuvW6iiO2u7FI20VnwOtLVQwpJl3N594hXJG17S",
            "active": true,
            "created_at": "2026-12-03T01:46:44+05:30"
        }
    ]
}
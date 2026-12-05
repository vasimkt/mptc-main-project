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
            "id": "stu-c2746410",
            "reg_no": "0002",
            "name": "AFFAN",
            "department": "CT",
            "semester": "Semester 6",
            "photo_path": "..\/uploads\/students\/students_20261204220450_d1ffa6cf.jpg",
            "email": "0002@mptc.local",
            "password_hash": "$2y$12$.obMrbFAz3nL6cKkAj0j8OwVH5HlhBPWIzb\/0qE\/CQ369fP9eFgQi",
            "active": true,
            "created_at": "2026-12-04T22:04:51+05:30",
            "batch": "B1"
        },
        {
            "id": "stu-05d456f1",
            "reg_no": "0001",
            "name": "MUHAMMED MEHAR KP",
            "department": "BM",
            "semester": "Semester 3",
            "photo_path": "..\/uploads\/students\/students_20261204222508_423c6cef.jpg",
            "email": "0001@mptc.local",
            "password_hash": "$2y$12$hbc6cXtLksC.lN4phiRBtuthZ7AoeqUIvcmaj.S1lWJnCyb9IhCTW",
            "active": true,
            "created_at": "2026-12-04T22:25:08+05:30",
            "batch": "B1"
        },
        {
            "id": "stu-eb5f154a",
            "reg_no": "24011100",
            "name": "TestStudent",
            "department": "BM",
            "semester": "Semester 1",
            "photo_path": "..\/uploads\/students\/students_20261204234327_69ab6f52.png",
            "email": "24011100@mptc.local",
            "password_hash": "$2y$12$I4I.U2q.NriFelD0v7CC2OcSoK0HwEtqQYVx6ZhJ1z\/aVPORDk5ZG",
            "active": true,
            "created_at": "2026-12-04T23:43:27+05:30",
            "batch": "B1"
        }
    ],
    "teachers": [
        {
            "id": "tch-1505bfa4",
            "staff_id": "0001",
            "full_name": "HARMIYA",
            "name": "HARMIYA",
            "department": "CT",
            "role": "Class Teacher",
            "designation": "Class Teacher",
            "assigned_class": "Semester 6",
            "subjects": [],
            "password_hash": "$2y$12$ksbIwSoJ6\/ymHrcIE7RGuusC3HH6V0IIlFMoSQDkF1TJZBo3MibU6",
            "mobile": "1234567890",
            "photo_path": "..\/uploads\/teachers\/teachers_20261204224959_5c550660.jpg",
            "active": true,
            "created_at": "2026-12-04T22:49:59+05:30"
        },
        {
            "id": "tch-c3005758",
            "staff_id": "STF111",
            "full_name": "Test",
            "name": "Test",
            "department": "BM",
            "role": "HOD",
            "designation": "HOD",
            "assigned_class": "1",
            "subjects": [
                "4132"
            ],
            "password_hash": "$2y$12$EzlRFgNPdxXepHHNwXw0EefP5\/L78MoQosdHhKJueDNOJyauvItV6",
            "mobile": "1010101010",
            "photo_path": "..\/uploads\/teachers\/teachers_20261204234157_e0fe137a.png",
            "active": true,
            "created_at": "2026-12-04T23:41:57+05:30"
        },
        {
            "id": "tch-ccd50b12",
            "staff_id": "STF123",
            "full_name": "test1",
            "name": "test1",
            "department": "CT",
            "role": "HOD",
            "designation": "HOD",
            "assigned_class": "4",
            "subjects": [
                "1243"
            ],
            "password_hash": "$2y$12$M4Z01UsF4Mi1IfLNAb239OxScMg7RbbVE4znTNdVqhBeBKC46qmb.",
            "mobile": "1111111112",
            "photo_path": "..\/uploads\/teachers\/teachers_20261204235918_b62b5441.png",
            "active": true,
            "created_at": "2026-12-04T23:59:18+05:30"
        },
        {
            "id": "tch-hod-ct",
            "staff_id": "HOD_CT01",
            "full_name": "Dr. Suresh Babu",
            "name": "Dr. Suresh Babu",
            "department": "CT",
            "role": "HOD",
            "designation": "Head of Department (CT)",
            "assigned_class": "",
            "subjects": [
                "6131C",
                "6132A",
                "5131"
            ],
            "password_hash": "$2y$12$uWl5OW8ZcmNF9aHpoh16uOLq7q\/HBdO3ydwTQE3lCSyrSzoTrQENC",
            "mobile": "9847100001",
            "active": true,
            "created_at": "2026-12-05T22:43:49+05:30"
        },
        {
            "id": "tch-subhod-ct",
            "staff_id": "SUBHOD_CT01",
            "full_name": "Anitha Krishnan",
            "name": "Anitha Krishnan",
            "department": "CT",
            "role": "Sub HOD",
            "designation": "Sub HOD · Computer Engineering",
            "assigned_class": "Semester 4",
            "subjects": [
                "4131",
                "4132",
                "4136"
            ],
            "password_hash": "$2y$12$ulPPgh74HZlUsGoabcbNx.GwB0EvTwdRhM4qj4yVu1msdNKVexQEW",
            "mobile": "9847100002",
            "active": true,
            "created_at": "2026-12-05T22:43:49+05:30"
        },
        {
            "id": "tch-1",
            "staff_id": "TCH_CT01",
            "full_name": "Meera Nair",
            "name": "Meera Nair",
            "department": "CT",
            "role": "Teacher",
            "designation": "Lecturer in Computer Engineering",
            "assigned_class": "Semester 6",
            "subjects": [
                "6131C",
                "6139C",
                "4131"
            ],
            "password_hash": "$2y$12$nN.PP5BzWKN61hzYCyc3j.3HKrob63PXi4uy7ZYUKkHfT\/kMgSmxq",
            "mobile": "9847100003",
            "active": true,
            "created_at": "2026-12-05T22:43:49+05:30"
        },
        {
            "id": "tch-2",
            "staff_id": "TCH_BM01",
            "full_name": "Rajesh Menon",
            "name": "Rajesh Menon",
            "department": "BM",
            "role": "Class Tutor",
            "designation": "Class Tutor · Biomedical",
            "assigned_class": "Semester 3",
            "subjects": [
                "3061",
                "3062",
                "3067"
            ],
            "password_hash": "$2y$12$hlDxYukbd88GFofXXIYSEuDAWgMOOzjXPEyNBh9hGWF94uvtFk492",
            "mobile": "9847100004",
            "active": true,
            "created_at": "2026-12-05T22:43:50+05:30"
        },
        {
            "id": "tch-3",
            "staff_id": "TCH_EE01",
            "full_name": "Deepa S",
            "name": "Deepa S",
            "department": "EE",
            "role": "Class Tutor",
            "designation": "Class Tutor · Electrical & Electronics",
            "assigned_class": "Semester 6",
            "subjects": [
                "6051A",
                "6057",
                "6001"
            ],
            "password_hash": "$2y$12$vqQkDKhnRy3a.7tctwYbvewBRTvqkmnTari6SPk43JXrwCOQkoMKK",
            "mobile": "9847100005",
            "active": true,
            "created_at": "2026-12-05T22:43:50+05:30"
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
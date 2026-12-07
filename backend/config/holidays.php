<?php

/** Settings for holidays consumed by Laravel and application services. */

// National regular and special non-working days. Special working days are omitted.
// 2026: Proclamation 1006 and the later Eid proclamations 1189 and 1264.
// https://pco.gov.ph/news_releases/pbbm-issues-proclamation-declaring-regular-holidays-special-non-working-days-for-2026/
// https://pco.gov.ph/news_releases/proclamation-no-1189-s-2026-declaring-friday-20-march-2026-a-regular-holiday-throughout-the-country-in-observance-of-eidl-fitr-feast-of-ramadhan/
// https://pco.gov.ph/news_releases/palace-declares-may-27-as-a-regular-holiday-for-eidl-adha-observance/
// 2027: Proclamation 1427; Eid dates will need adding after later proclamations.
// https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/7/102791
return [
    2026 => [
        '2026-01-01' => "New Year's Day", '2026-02-17' => 'Chinese New Year',
        '2026-03-20' => "Eid'l Fitr", '2026-04-02' => 'Maundy Thursday',
        '2026-04-03' => 'Good Friday', '2026-04-04' => 'Black Saturday',
        '2026-04-09' => 'Araw ng Kagitingan', '2026-05-01' => 'Labor Day',
        '2026-05-27' => "Eid'l Adha", '2026-06-12' => 'Independence Day',
        '2026-08-21' => 'Ninoy Aquino Day', '2026-08-31' => 'National Heroes Day',
        '2026-11-01' => "All Saints' Day", '2026-11-02' => "All Souls' Day",
        '2026-11-30' => 'Bonifacio Day', '2026-12-08' => 'Immaculate Conception',
        '2026-12-24' => 'Christmas Eve', '2026-12-25' => 'Christmas Day',
        '2026-12-30' => 'Rizal Day', '2026-12-31' => 'Last Day of the Year',
    ],
    2027 => [
        '2027-01-01' => "New Year's Day", '2027-02-06' => 'Chinese New Year',
        '2027-03-25' => 'Maundy Thursday', '2027-03-26' => 'Good Friday',
        '2027-03-27' => 'Black Saturday', '2027-04-09' => 'Araw ng Kagitingan',
        '2027-05-01' => 'Labor Day', '2027-06-12' => 'Independence Day',
        '2027-08-21' => 'Ninoy Aquino Day', '2027-08-30' => 'National Heroes Day',
        '2027-11-01' => "All Saints' Day", '2027-11-02' => "All Souls' Day",
        '2027-11-30' => 'Bonifacio Day', '2027-12-08' => 'Immaculate Conception',
        '2027-12-24' => 'Christmas Eve', '2027-12-25' => 'Christmas Day',
        '2027-12-30' => 'Rizal Day', '2027-12-31' => 'Last Day of the Year',
    ],
];

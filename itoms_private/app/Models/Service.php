<?php
namespace ITOMS;
/** Light active-record style access for the monitored_services table. Business rules live in Services. */
class Service extends Model { protected static string $table = 'monitored_services'; }

<?php
namespace ITOMS;
/** Light active-record style access for the tickets table. Business rules live in Services. */
class Ticket extends Model { protected static string $table = 'tickets'; }

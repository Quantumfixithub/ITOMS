<?php
namespace ITOMS;
/** Light active-record style access for the notifications table. Business rules live in Services. */
class Notification extends Model { protected static string $table = 'notifications'; }

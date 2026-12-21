<?php
namespace ITOMS;
/** Light active-record style access for the users table. Business rules live in Services. */
class User extends Model { protected static string $table = 'users'; }

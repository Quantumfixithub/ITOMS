<?php
namespace ITOMS;
/** Light active-record style access for the roles table. Business rules live in Services. */
class Role extends Model { protected static string $table = 'roles'; }

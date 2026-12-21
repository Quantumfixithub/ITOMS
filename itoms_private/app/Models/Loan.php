<?php
namespace ITOMS;
/** Light active-record style access for the loan_requests table. Business rules live in Services. */
class Loan extends Model { protected static string $table = 'loan_requests'; }

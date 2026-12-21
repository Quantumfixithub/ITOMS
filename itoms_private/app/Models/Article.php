<?php
namespace ITOMS;
/** Light active-record style access for the kb_articles table. Business rules live in Services. */
class Article extends Model { protected static string $table = 'kb_articles'; }

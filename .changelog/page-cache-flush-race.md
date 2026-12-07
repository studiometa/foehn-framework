### Fixed

- A page cache flush, purge or sweep that runs while another request writes or deletes a cached page no longer emits a PHP warning (`rmdir(): Directory not empty`, `unlink(): No such file or directory`). An error tracker reported these warnings as errors. The page written during the flush stays, and the operation goes on.
- A page cache write that a flush interrupts no longer emits a PHP warning. The page is not stored, and the next request renders it again.
- A page cache hit whose file a flush deletes after the lookup is now a miss, and WordPress renders the page. Before, PHP sent an empty response with a `200` status.

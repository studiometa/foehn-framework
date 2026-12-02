### Fixed

- The `-db` image starts its database again on a site updated to 0.12.0. The new base image gives the `mysql` user another uid, so MariaDB could not read the data files that the earlier image wrote, and the site did not start. At boot, the image now gives a data directory that belongs to another user back to `mysql`. A project does not have to do anything.

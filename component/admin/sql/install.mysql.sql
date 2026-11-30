CREATE TABLE IF NOT EXISTS `#__cmsmanager_connector` (
  `setting` varchar(24) NOT NULL,
  `value` varchar(128) NOT NULL,
  PRIMARY KEY (`setting`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO `#__cmsmanager_connector` (`setting`, `value`) VALUES ('enabled','0'), ('hash',''), ('last_access','0');

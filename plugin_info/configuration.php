<?php
   /* This file is part of Jeedom.
    *
    * Jeedom is free software: you can redistribute it and/or modify
    * it under the terms of the GNU General Public License as published by
    * the Free Software Foundation, either version 3 of the License, or
    * (at your option) any later version.
    *
    * Jeedom is distributed in the hope that it will be useful,
    * but WITHOUT ANY WARRANTY; without even the implied warranty of
    * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
    * GNU General Public License for more details.
    *
    * You should have received a copy of the GNU General Public License
    * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
    */

    /* Developers debug features */
    require_once __DIR__.'/../core/config/Abeille.config.php';
    if (file_exists(dbgFile)) {
        $dbgDeveloperMode = true;
        $GLOBALS['dbgDeveloperMode'] = true;
        echo '<script>var js_dbgDeveloperMode = '.$dbgDeveloperMode.';</script>'; // PHP to JS

        $dbgConfig = json_decode(file_get_contents(dbgFile), true);
        if (isset($dbgConfig["defines"])) {
            $arr = $dbgConfig["defines"];
            foreach ($arr as $idx => $value) {
                if ($value == "Tcharp38")
                    $GLOBALS['dbgTcharp38'] = true;
            }
        }

        include_once __DIR__."/../core/php/AbeilleGit.php"; // For 'switchBranch' support

        /* Dev mode: enabling PHP errors logging */
        error_reporting(E_ALL);
        ini_set('error_log', __DIR__.'/../../../log/AbeillePHP.log');
        ini_set('log_errors', 'On');
    }

    require_once __DIR__.'/../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');
    if (!isConnect()) {
        include_file('desktop', '404', 'php');
        die();
    }

    require_once __DIR__.'/../core/class/Abeille.class.php';
    include_once __DIR__."/../core/php/AbeilleInstall.php";

    /* Reading version */
    $file = fopen(__DIR__."/Abeille.version", "r");
    $line = fgets($file); // Should be a comment
    $abeilleVersion = trim(fgets($file)); // Should be Abeille's version
    fclose($file);

    /* List of available firmwares */
    $fwListZgV1 = [];
    $fwListZgV2 = [];
    foreach (ls(__DIR__.'/../resources/fw_zigate', 'zigatev*.bin') as $fwName) {
        $fwVers = substr($fwName, 0, -4); // Removing ".bin" suffix
        if (substr($fwVers, -4) == "-dev") {
            /* FW for developer mode only */
            if (!isset($dbgDeveloperMode) || ($dbgDeveloperMode == false))
                continue; // Not in developer mode. Ignoring this FW
            $fwVers = substr($fwVers, 0, -4); // Removing "-dev" suffix
        }
        $zigateV = substr($fwVers, 7, 1); // 'zigatevX-xxx' => 'X'
        $fwVers = substr($fwVers, 9); // Removing "zigatevX-" prefix
        if ($zigateV == "1")
            $fwListZgV1[$fwName] = $fwVers;
        else
            $fwListZgV2[$fwName] = $fwVers;
    }
    if (isset($dbgDeveloperMode)) {
        $fwListZgV1["CUSTOM"] = "{{Autre}}";
        $fwListZgV2["CUSTOM"] = "{{Autre}}";
    }

    echo '<script>var js_wifiLink = "'.wifiLink.'";</script>'; // PHP to JS
    echo '<script>var js_maxGateways = "'.maxGateways.'";</script>'; // PHP to JS
    sendVarToJS('js_fwListZgV1', $fwListZgV1);
    sendVarToJS('js_fwListZgV2', $fwListZgV2);

    /* Get serial port details using 'udevadm' */
    function addPortDetails($shortName) {

        $vendor = "";
        $model = "";
        $byId = [];
		foreach (explode("\n", shell_exec("udevadm info --name=/dev/$shortName --query=all")) as $line) {
			if (strpos($line, 'E: ID_VENDOR=') !== false) {
				$vendor = trim(str_replace(array('E: ID_VENDOR=', '"'), '', $line));
                continue;
			}
			if (strpos($line, 'E: ID_MODEL=') !== false) {
				$model = trim(str_replace(array('E: ID_MODEL=', '"'), '', $line));
                continue;
			}
			if (strpos($line, 'E: DEVLINKS=') !== false) {
				$serial_by_ids = explode(' ', trim(str_replace(array('E: DEVLINKS=', '"'), '', $line)));
				foreach ($serial_by_ids as $devLink) {
					if (strpos($devLink, '/serial/by-id') === false)
                        continue;
                    /* Note: devLink may not exist. Ignoring then */
                    if (file_exists(trim($devLink)))
                        $byId[] = trim($devLink);
				}
			}
        }

        if (count($byId) != 0) {
            foreach ($byId as $serialById) {
                // $serialById=/dev/serial/by-id/xxx
                $port = [];
                $port['real'] = $serialById;
                $port['name'] = substr($serialById, 12)." ($shortName, $vendor, $model)";
                $GLOBALS['portsList'][] = $port;
            }
        } else {
            $port = [];
            $port['real'] = "/dev/$shortName"; // Real port name
            $port['name'] = $shortName; // Default visible name
            if (($vendor != "") || ($model != ""))
                $port['name'] .= " ($vendor, $model)";
            $GLOBALS['portsList'][] = $port;
        }
    }

    /* Listing possible USB/serial ports */
    $GLOBALS['portsList'] = [];
    foreach (ls('/dev/', 'ttyUSB*') as $value) {
        addPortDetails($value);
    }
    foreach (ls('/dev/', 'ttyACM*') as $value) { // Modem serial without modem
        addPortDetails($value);
    }
    foreach (ls('/dev/', 'ttyS*') as $value) {
        addPortDetails($value);
    }
    foreach (ls('/dev/', 'tty*') as $value) {
        // Ignoring ttyUSBx, ttyACMx or ttySx already in the list
        if (substr($value, 0, 6) == "ttyUSB")
            continue;
        if (substr($value, 0, 6) == "ttyACM")
            continue;
        if (substr($value, 0, 4) == "ttyS")
            continue;
        if (substr($value, 0, 5) == "ttyGS") // Gadget Serial.. could not be a Zigate
            continue;
        $port = [];
        $port['real'] = "/dev/$value";
        $port['name'] = $value;
        $GLOBALS['portsList'][] = $port;
    }

    /* Serial ports last step: ensure that current working port is in the list.
       Note that this is only required since '/dev/serial/by-id' could be used prior to '/dev/ttyXX' */
    $gateways = [];
    for ($gtwId = 1; $gtwId <= maxGateways; $gtwId++) {
        $enabled = config::byKey('ab::gtwEnabled'.$gtwId, 'Abeille', 'N');
        $eqLogic = eqLogic::byLogicalId("Abeille$gtwId/0000", 'Abeille');
        if (!$eqLogic)
            continue;
        $cmds = []; // Info cmds
        foreach($eqLogic->getCmd() as $jCmd) {
            if ($jCmd->getType() != "info")
                continue;
            $cmdLogicId = $jCmd->getLogicalId();
            $cmds[$cmdLogicId] = Array(
                "id" => $jCmd->getId(),
                "value" => $jCmd->execCmd() // Current value
            );
        }

        $gtwSubType = config::byKey("ab::gtwSubType$gtwId", 'Abeille', '', true);
        $gateways[$gtwId] = array(
            "id" => $gtwId,
            "enabled" => $enabled, // 'Y' or 'N'
            "cmds" => $cmds, // Array of cmds, sorted by cmd logic ID
            "subType" => $gtwSubType
        );
        if ($enabled != 'Y')
            continue;

        $gtwType = config::byKey("ab::gtwType$gtwId", 'Abeille', 'zigate', true);
        if (($gtwType == "zigate") && ($gtwSubType == "WIFI"))
            continue;

        $gtwPort = config::byKey("ab::gtwPort$gtwId", 'Abeille', '', true);
        $found = false;
        foreach($GLOBALS['portsList'] as $p) {
            if ($p['real'] == $gtwPort) {
                $found = true;
                break; // Ok, in the list
            }
        }
        if (!$found) {
            if (file_exists($gtwPort)) {
                // Port still exists but not longer in the list ... Adding
                // Note this may be due to use of '/dev/serial/by-id' prior to '/dev/ttyXX'
                $port = [];
                $port['real'] = $gtwPort;
                $port['name'] = $gtwPort;
                $GLOBALS['portsList'][] = $port;
            }
            // else... this is unexpected. Not in the list and selected should lead to error for an active Zigate
        }
    }
    sendVarToJS('js_gateways', $gateways);

    /* Returns current cmd value identified by its Jeedom logical ID name */
    function getCmdValueByLogicId($eqId, $logicId) {
        $cmd = AbeilleCmd::byEqLogicIdAndLogicalId($eqId, $logicId);
        if (!is_object($cmd))
            return "";
        return $cmd->execCmd();
    }

    /* Returns cmd ID identified by its Jeedom logical ID name */
    function getCmdIdByLogicId($eqId, $logicId) {
        $cmd = AbeilleCmd::byEqLogicIdAndLogicalId($eqId, $logicId);
        if (!is_object($cmd))
            return "";
        return $cmd->getId();
    }

    function displayGateway($gtwId) {

        global $dbgTcharp38, $dbgDeveloperMode, $portsList;
        $eqLogic = eqLogic::byLogicalId('Abeille'.$gtwId.'/0000', 'Abeille');
        if ($eqLogic)
            $eqId = $eqLogic->getId();

        echo '<div class="form-group">';
            echo '<div class="col-lg-3">';
                echo '<h4>';
                    echo 'Passerelle '.$gtwId;
                echo '</h4>';
            echo '</div>';
            echo '<div class="col-lg-9">';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Nom}} : </label>';
            echo '<div class="col-lg-4">';
                if (Abeille::byLogicalId('Abeille'.$gtwId.'/0000', 'Abeille')) {
                    $zgName = Abeille::byLogicalId('Abeille'.$gtwId.'/0000', 'Abeille')->getName();
                } else {
                    $zgName = "";
                }
                echo '<input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="'.$zgName.'" readonly title="{{Nom de la zigate; N\'est modifiable que via la page de gestion d\'Abeille après sauvegarde.}}">';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Type}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<select id="idSelGtwType'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwType'.$gtwId.'" onchange="gtwTypeChanged('.$gtwId.')"  title="{{Type de clef}}" style="width:49%; display:inline-block; margin-right:1%">';
                    echo '<option value="zigate" selected>{{Zigate}}</option>';
                    if (isset($dbgTcharp38))
                        echo '<option value="ezsp">{{EmberZnet/EZSP}}</option>';
                echo '</select>';
                echo '<select id="idZigateSubType'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwSubType'.$gtwId.'" onchange="gtwSubTypeChanged('.$gtwId.')"  title="{{Modèle de clef}}" style="width:49%; display:inline-block; margin-left:1%">';
                    echo '<option value="USB" selected>{{USB v1}}</option>';
                    echo '<option value="WIFI">{{WIFI/Ethernet}}</option>';
                    echo '<option value="PI">{{PI v1}}</option>';
                    echo '<option value="DIN">{{DIN v1}}</option>';
                    echo '<option value="USBv2">{{USB +/v2}}</option>';
                    echo '<option value="PIv2">{{PI +/v2}}</option>';
                    echo '<option value="DINv2">{{DIN +/v2}}</option>';
                echo '</select>';
                echo '<select id="idEzspSubType'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwSubType'.$gtwId.'" onchange="gtwSubTypeChanged('.$gtwId.')"  title="{{Modèle de clef}}" style="display:none; width:49%; display:inline-block; margin-left:1%">';
                    echo '<option value="DEFAULT" selected>{{Défaut}}</option>';
                echo '</select>';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Port série}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<select id="idSelSP'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwPort'.$gtwId.'" title="{{Port série si zigate USB, Pi ou DIN}}" disabled>';
                    echo '<option value="none" selected>{{Aucun}}</option>';
                    echo '<option value="'.wifiLink.$gtwId.'" >{{WIFI'.$gtwId.'}}</option>';
                    // echo '<option value="/dev/monitZigate'.$gtwId.'" >{{Monit'.$gtwId.'}}</option>'; // Tcharp38: How is it used ?
                    // Issue with jeedom::getUsbMapping() not stable (#2770) => Using local code
                    // foreach (jeedom::getUsbMapping('', true) as $name => $value) {
                    //     $value2 = substr($value, 5); // Remove '/dev/'
                    //     if ($value2 == "ttyS1")
                    //         $name .= ", Orange Pi Zero";
                    //     echo '<option value="'.$value.'">'.$value2.' ('.$name.')</option>';
                    // }
                    // KiwiHC16: 3 lignes suivantes necessaire pour KiwiHC16. Dans mon multi Zigate j ai des liens créés automatiquement pour ne pas les melanger lors d un reboot.
                    // foreach (ls('/dev/', 'tty*') as $value) {
                    //      echo '<option value="/dev/'.$value.'">'.$value.'</option>';
                    // }
                    foreach ($portsList as $p) {
                         echo '<option value="'.$p['real'].'">'.$p['name'].'</option>';
                    }
                echo '</select>';
            echo '</div>';
            echo '<div class="col-lg-5">';
                echo '<div id="idCommTest'.$gtwId.'" >';
                    echo '<a id="idCheckSP'.$gtwId.'" class="btn btn-default" onclick="checkSerialPort('.$gtwId.')" title="{{Test de lecture de la version du firmware}}"><i class="fas fa-sync"></i> {{Tester}}</a>';
                    echo '<a class="serialPortStatus'.$gtwId.' ml4px" title="{{Status de communication avec la zigate. Voir \'AbeilleConfig.log\' si \'NOK\'.}}">';
                        echo '<span class="label label-success" style="font-size:1em">-?-</span>';
                    echo '</a>';
                    if (isset($dbgDeveloperMode))
                        echo '<a class="btn btn-danger ml4px" onclick="installTTY()" title="{{Tentative de libération du port qui pourrait être utilisé par la console}}"><i class="fas fa-sync"></i> {{Libérer}}</a>';
                echo '</div>';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Adresse IP (IP:Port)}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<input id="idWifiAddr'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwIpAddr'.$gtwId.'" placeholder="{{<adresse>:<port>}}" title="{{Adresse IP:Port si zigate Wifi. 9999 est le port par défaut d\'une Zigate WIFI. Mettre 23 si vous utilisez ESP-Link.}}" />';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Firmware}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<input abGtwId="'.$gtwId.'" abCmdLogicId="FW-Version" id="idFwVersion'.$gtwId.'" type="text" value="" title="{{Version actuelle du firmware}}" readonly style="width:50%">';
                echo '<a id="idReadFwB'.$gtwId.'" class="btn btn-default form-control" onclick="checkSerialPort('.$gtwId.')" title="{{Lecture de la version du firmware}}"  style="width:50%"><i class="fas fa-sync"></i> {{Lire}}</a>';
            echo '</div>';
            echo '<div class="col-lg-5">';
                    echo '<div id="idUpdFw'.$gtwId.'">';
                    echo '<a id="idupdateZigateFw'.$gtwId.'" class="btn btn-danger" onclick="updateZigateFw('.$gtwId.')" title="{{Programmation du FW selectionné}}"><i class="fas fa-sync"></i> {{Mettre-à-jour}}</a>';
                    echo '<select id="idFW'.$gtwId.'" style="width:160px; margin-left:4px" title="{{Firmwares disponibles}}">';

                    // // Which Zigate version ?
                    // $zgType = config::byKey('ab::gtwSubType'.$gtwId, 'Abeille', 'USB');
                    // if (($zgType == "PIv2") || ($zgType == "DINv2")) {
                    //     $z = "2";
                    //     $defaultFw = "0005-0322-opdm";
                    // } else {
                    //     $z = "1";
                    //     $defaultFw = "0004-0323-opdm";
                    // }
                    // foreach (ls(__DIR__.'/../resources/fw_zigate', 'zigatev'.$z.'*.bin') as $fwName) {
                    //     $fwVers = substr($fwName, 0, -4); // Removing ".bin" suffix
                    //     if (substr($fwVers, -4) == "-dev") {
                    //         /* FW for developer mode only */
                    //         if (!isset($dbgDeveloperMode) || ($dbgDeveloperMode == false))
                    //             continue; // Not in developer mode. Ignoring this FW
                    //         $fwVers = substr($fwVers, 0, -4); // Removing "-dev" suffix
                    //     }
                    //     $fwVers = substr($fwVers, 9); // Removing "zigatevX-" prefix
                    //     if ($fwVers == $defaultFw) // Default firwmare
                    //         echo '<option value='.$fwName.' selected>'.$fwVers.'</option>'; // Selecting default choice
                    //     else
                    //         echo '<option value='.$fwName.'>'.$fwVers.'</option>';
                    // }
                    // if (isset($dbgDeveloperMode))
                    //     echo '<option value=CUSTOM>{{Autre}}</option>';
                    echo '</select>';
                echo '</div>';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Canal Zigbee}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<input abGtwId="'.$gtwId.'" abCmdLogicId="Network-Channel" type="text" value="" title="{{Dernier canal utilisé}}" readonly style="width:49%; display:inline-block; margin-right:1%">';
                echo '<select id="idChanChoice-'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwChan'.$gtwId.'" title="{{Canal choisi}}" style="width:49%; display:inline-block; margin-left:1%" onchange="zigbeeChannelChanged('.$gtwId.')">';
                    echo '<option value=0 selected>auto</option>';
                    echo '<option value="">auto</option>';
                    echo '<option value=11>11</option>'; // Defaulting channel 11
                    for ($i = 12; $i < 27; $i++) {
                        echo '<option value='.$i.'>'.$i.'</option>';
                    }
                    echo '</select>';
            echo '</div>';
        echo '</div>';

        echo '<div class="form-group">';
            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{Status}} : </label>';
            echo '<div class="col-lg-4">';
                echo '<select id="idSelGtwStatus'.$gtwId.'" class="configKey form-control" data-l1key="ab::gtwEnabled'.$gtwId.'" onchange="gtwStatusChanged('.$gtwId.')" title="{{Activer ou désactiver l\'utilisation de cette zigate.}}">';
                    echo '<option value="" disabled hidden>{{Désactivée}}</option>';
                    echo '<option value="N" selected>{{Désactivée}}</option>';
                    echo '<option value="Y">{{Activée}}</option>';                
                echo '</select>';
            echo '</div>';
        echo '</div>';
    }
?>

<style>
    .confs1 {
        width: 300px;
        margin-right: 4px;
    }
    .ml4px {
        margin-left: 4px;
    }
    /* .abStyle-enabled {
        background-color: #d4edda !important;
        color: #155724 !important;
    }
    .abStyle-disabled {
        background-color: #f8d7da !important;
        color: #721c24 !important;
    } */
</style>

<form class="form-horizontal">
    <fieldset>
        <legend><i class="fa fa-list-alt"></i><strong> {{Général}}</strong></legend>
        <div>
            <!-- <p><i> Suivez toutes les dernieres informations <a href="https://community.jeedom.com/t/news-de-la-ruche-par-abeille-plugin-abeille/26524"><strong>sur ce forum</strong> </a>.</i></p>
            <p><i> Les discussions et questions se feront via <a href="https://community.jeedom.com/tags/plugin-abeille"><strong>ce forum</strong> </a>. Pensez à mettre le flag "plugin-abeille" dans tous vos posts.</i></p> -->
            <!-- <p><i> Note: si vous souhaitez de l'aide, ne passez pas par les fonctions integrées de jeedom car je recois les requetes sans pouvoir contacter les personnes en retour. Passez par le forum.</i></p> -->
            <p><i> {{Note: Pour toute demande de support, passez par ce lien}}: <a href="https://github.com/KiwiHC16/Abeille/issues"><strong>Github</strong></a>.</i></p>
            <p><i> {{Note: Ne pas activer la fonction 'Heartbeat' pour l'instant. Pas encore de support.}}</i></p>
        </div>
        <div class="form-group">
            <div class="col-lg-6">
                <div class="form-group">
                    <label class="col-lg-3 control-label" data-toggle="tooltip" title="{{Version interne du plugin Abeille}}">{{Version interne}} : </label>
                    <div class="col-lg-4">
                        <?php
                        echo '<input type="text" class="form-control" title="{{Version interne du plugin Abeille}}" value="'.$abeilleVersion.'" readonly>';
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="form-group">
                <!-- <div class="col-lg-5"> -->
                    <?php
                        /* Developers only: display current branch & allows to switch to another one */
                        if (isset($dbgDeveloperMode) && ($dbgDeveloperMode == true)) {
                            echo '<label class="col-lg-3 control-label" data-toggle="tooltip">{{GIT : }}</label>';
                            /* TODO: Check if GIT repo & GIT present */
                            if (gitIsRepo() == false) {
                                echo "Pas sous GIT";
                            } else {
                                $localChanges = gitHasLocalChanges();
                                if ($localChanges == true)
                                    echo '<div title="Branche courante. Contient des MODIFICATIONS LOCALES !!" class="label label-danger" style="font-size:1em">';
                                else
                                    echo '<div title="Branche courante" class="label label-success" style="font-size:1em">';
                                $localBranch = gitGetCurrentBranch();
                                echo '<script>var js_curBranch = "'.$localBranch.'";</script>'; // PHP to JS
                                echo $localBranch;
                                echo '</div>';
                                /* List branches */
                                gitFetchAll(true);
                                $Branches = gitGetAllBranches();
                                echo '<select id="idBranch" class="ml4px" style="width:140px" title="{{Branches dispos}}">';
                                foreach ($Branches as $b) {
                                    if ($b == '')
                                        continue;
                                    $b = substr($b, 2);
                                    if (substr($b, 0, 8) == "remotes/")
                                        $b2 = substr($b, 8); // Remove 'remotes/'
                                    else
                                        $b2 = $b;
                                    echo '<script>console.log("branch='.$b.'")</script>';
                                    if ($b == $localBranch)
                                        echo '<option value="'.$b.'" selected>'.$b2.'</option>';
                                    else
                                        echo '<option value="'.$b.'">'.$b2.'</option>';
                                }
                                echo '</select>';
                                echo '<a id="idSwitchBranch" class="btn btn-warning ml4px" title="{{Suppression des modifs locales, basculement sur la branche selectionnée, et redémarrage.}}">{{Mettre-à-jour}}</a>';
                            }
                        }
                    ?>
                <!-- </div> -->
                </div>
            </div>
        </div>
        <div class="form-group">
            <div class="col-lg-6">
                <div class="form-group">
                    <label class="col-lg-3 control-label" data-toggle="tooltip" >{{Objet parent}} : </label>
                    <div class="col-lg-4" title="{{Objet parent (ex: une pièce de la maison) par défaut pour toute nouvelle zigate. Peut être changé plus tard via la page de gestion d'Abeille en cliquant sur la ruche correspondante}}.">
                        <select class="configKey form-control" data-l1key="ab::defaultParent">
                            <?php
                                foreach (jeeObject::all() as $object) {
                                    echo '<option value="' . $object->getId() . '">' . $object->getName() . '</option>';
                                }
                            ?>
                        </select>
                    </div>
                    <div class="col-lg-5">
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
            </div>
        </div>

        <legend>
            <i class="fa fa-list-alt"></i><strong> {{Passerelles}}</strong>
            <?php
            echo '<a class="btn btn-primary btn-xs" target="_blank" href="'.urlUserMan.'/PageConfig.html"><i class="fas fa-book"></i>{{Documentation}}</a>';
            ?>
        </legend>
        <div id="idZigates">
            <!-- Display dependancies -->
            <div class="form-group">
                <div class="col-lg-3">
                    <h4>{{Dépendances optionnelles}}</h4>
                </div>
                <div class="col-lg-9">
                </div>
            </div>

            <div class="form-group">
                <div class="col-lg-6">
                    <div class="form-group">
                        <label class="col-lg-3 control-label" data-toggle="tooltip" title="Wiring PI est nécéssaire pour les Zigates de type PI">{{Wiring Pi}} : </label>
                        <div id="idWiringPi" class="col-lg-4">
                            <input id="idWiringPiStatus" type="text" class="form-control" title="{{Status d'installation du package Wiring PI}}" readonly>
                            <!-- <a class="WiringPiStatus" title="">
                                <span class="label label-success" style="font-size:1em;">-?-</span>
                            </a> -->
                        </div>
                        <div class="col-lg-5">
                            <a class="btn btn-default" id="bt_installWiringPi" title="{{Installation du package}}"><i class="fas fa-sync"></i> {{Installer}}</a>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label class="col-lg-3 control-label" data-toggle="tooltip" title="Socat est nécéssaire pour les Zigates de type Wifi/Eth">{{Socat}} : </label>
                        <div class="col-lg-4">
                            <input id="idSocatStatus" type="text" class="form-control" title="{{Status d'installation du package socat}}" readonly>
                        </div>
                        <!-- <div id="idSocat'.$gtwId.'" class="col-lg-6">
                            <a class="socatStatus" title="Status d'installation du package socat">
                                <span class="label label-success" style="font-size:1em;">-?-</span>
                            </a>
                            </div> -->
                        <div class="col-lg-5">
                            <a class="btn btn-default" id="bt_installSocat" title="{{Installation du package}}"><i class="fas fa-sync"></i> {{Installer}}</a>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label class="col-lg-3 control-label" data-toggle="tooltip" title="PiGpio est nécéssaire pour les Zigates de type PI">{{PiGpio}} : </label>
                        <div id="idPiGpio" class="col-lg-4">
                            <input id="idPiGpioStatus" type="text" class="form-control" title="{{Status d'installation du package PiGpio}}" readonly>
                            <!-- <a class="PiGpioStatus" title="">
                                <span class="label label-success" style="font-size:1em;">-?-</span>
                            </a> -->
                        </div>
                        <div class="col-lg-5">
                            <a class="btn btn-default" id="bt_installPiGpio" title="{{Installation du package}}"><i class="fas fa-sync"></i> {{Installer}}</a>
                        </div>
                    </div>
                </div>

                <!-- <div class="form-group"> -->
                    <div class="col-lg-6">
                        <div class="form-group">
                            <label class="col-lg-3 control-label" data-toggle="tooltip" >{{Lib GPIO à utiliser}} : </label>
                            <div class="col-lg-4" title="{{Librairie à utiliser pour le controle des GPIO pour la PiZigate.}}">
                                <select id="idGpioLib" class="configKey form-control" data-l1key="ab::defaultGpioLib">
                                    <option value="PiGpio">PiGpio</option>
                                    <option value="WiringPi">WiringPi</option>
                                </select>
                            </div>
                            <div class="col-lg-5">
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                    </div>
                <!-- </div> -->
            </div>

            <!-- Display 2 gateways per line -->
            <?php
            // How many zigates to display ? (check if enabled or not)
            $maxId = 1;
            for ($gtwId = 1; $gtwId <= maxGateways; $gtwId++) {
                $status = config::byKey('ab::gtwEnabled'.$gtwId, 'Abeille', 'N');
                if ($status == "Y")
                    $maxId = $gtwId;
            }
            if (($maxId % 2) !== 0)
                $maxId++;
            // Now displaying up to $maxId aligned on multiple of 2
            for ($gtwId = 1, $zgG = 1; $gtwId <= maxGateways; $gtwId++, $zgG++) {
                if ($gtwId > $maxId)
                    echo '<div id="idGtwGroup'.$zgG.'" class="form-group" style="display:none">';
                else {
                    echo '<div id="idGtwGroup'.$zgG.'" class="form-group">';
                    $lastDisplayedG = $zgG;
                }
                echo '<div class="col-lg-6">';
                    displayGateway($gtwId);
                echo '</div>';
                $gtwId++;
                if ($gtwId <= maxGateways) {
                    echo '<div class="col-lg-6">';
                        displayGateway($gtwId);
                    echo '</div>';
                }
                echo '</div>';
            }
            echo '<script>lastDisplayedG = '.$lastDisplayedG.'</script>';
            echo '<script>maxGateways = '.maxGateways.'</script>';
            echo '<a id="idshowMoreGatewaysB" class="btn btn-success" onclick="showMoreGateways()">{{Plus de passerelles}}</a>';
            echo '<a id="idshowLessGatewaysB" class="btn btn-success" onclick="showLessGateways()" style="display:none;margin-left:8px">{{Moins de passerelles}}</a>';
        ?>
        </div>

        <!-- Tcharp38: Not reliable enough to bring useful info to end user (ex: it is always ok for me while it tells me not enough space for upgrade).
        To be revisited. Moreover, better to rely on integrity to know if potential space issues. -->
        <!-- <legend>
            <i class="fa fa-list-alt"></i> {{Mise à jour (Vérification)}}
            <a id="idUpdateCheckShowHide" class="btn btn-success" >{{Afficher}}</a>
        </legend>
        <div id="UpdateCheck">
            < ?php
                Abeille_pre_update_analysis(0, 1);
            ? >
        </div> -->

        <legend>
            <i class="fa fa-list-alt"></i><strong> {{Options avancées}}</strong>
            <a id="idAdvOptionsShowHide" class="btn btn-success" >{{Afficher}}</a>
        </legend>
        <div id="idAdvOptions">
            <div>
                <p><i>{{Attention ! Ne touchez des éléments de cette section que si vous savez parfaitement de quoi il en retourne.}}</i></p>
            </div>

            <?php if (validMd5Exists()) { ?>
            <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Vérifie l'integrité du plugin}}">{{Test d'intégrité}} : </label>
                <div class="col-lg-5">
                    <input type="button" onclick="checkIntegrity()" value="{{Lancer}}" title="Lance le test d'intégrité">
                    <a class="integrityStatus ml4px" title="{{Status d'intégrité d'Abeille. Voir 'AbeilleConfig.log' si 'NOK'.}}">
                        <span class="label label-success" style="font-size:1em">-?-</span>
                    </a>
                </div>
            </div>
            <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Supprime les fichiers locaux inutiles si test d'intégrité OK}}">{{Nettoyage des fichiers non requis : }}</label>
                <div class="col-lg-5">
                    <input id="idCleanUpB" type="button" onclick="cleanUp()" value="{{Lancer}}" " title="Lance le nettoyage si le test d'intégrité est OK" disabled>
                </div>
            </div>
            <?php } ?>

            <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Blocage interrogation LQI à minuit}}">{{Blocage interrogation LQI à minuit}} : </label>
                <div class="col-lg-5">
                    <select class="configKey form-control" data-l1key="ab::preventLQIAutoUpdate" style="width:150px" data-toggle="tooltip" title="{{Si 'oui', empêche l'interrogation du réseau tout les jours à minuit}}">
                        <option value="yes">{{Oui}}</option>
                        <option value="no" selected>{{Non}}</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Empêche un cycle off/on sur les Zigates USB plantées}}">{{Blocage cycle OFF/ON Zigates USB}} : </label>
                <div class="col-lg-5">
                    <select class="configKey form-control" data-l1key="ab::preventUsbPowerCycle" style="width:150px" data-toggle="tooltip" title="{{Si 'Oui', empêche un cycle OFF/ON sur les Zigates USB plantées}}">
                        <option value="Y">{{Oui}}</option>
                        <option value="N" selected>{{Non}}</option>
                    </select>
                </div>
            </div>

            <!-- <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Force le mode 'hybride' pour les Zigates}}">{{Zigates en mode 'hybride'}} : </label>
                <div class="col-lg-5">
                    <select class="configKey form-control" data-l1key="ab::forceZigateHybridMode" style="width:150px" data-toggle="tooltip" title="{{Si 'Oui', les Zigates fonctionnent en mode 'hybride' au lieu de 'brut'}}">
                        <option value="Y">{{Oui}}</option>
                        <option value="N" selected>{{Non}}</option>
                    </select>
                </div>
            </div> -->

            <div class="form-group">
                <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Mode dédié aux développeurs}}">{{Mode developpeur}} : </label>
                <div class="col-lg-5">
                    <?php
                        if (file_exists(dbgFile))
                            echo '<input type="button" onclick="xableDevMode(0)" value="{{Désactiver}}" title="{{Désactive le mode développeur}}">';
                        else
                            echo '<input type="button" onclick="xableDevMode(1)" value="{{Activer}}" title="{{Active le mode développeur}}">';
                    ?>
                </div>
            </div>

		    <!-- Following functionalities are visible only if 'tmp/debug.json' file exists (developer mode). -->
            <?php if (isset($dbgConfig)) { ?>

                <div class="form-group">
                    <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Liste des messages désactivés dans 'AbeilleParser.log'}}">{{Parser; Messages désactivés}} : </label>
                    <div class="col-lg-5">
                    <?php if (isset($dbgConfig['dbgParserLog'])) {
                        $dbgParserLog = implode(" ", $dbgConfig['dbgParserLog']);
                        echo '<input type="text" id="idParserLog" title="AbeilleParser messages type to disable (ex: 8000)" style="width:400px" value="'.$dbgParserLog.'">';
                    } else
                        echo '<input type="text" id="idParserLog" title="AbeilleParser messages type to disable (ex: 8000)" style="width:400px">';
                    ?>
                    <input type="button" onclick="saveDbgChanges()" value="{{Sauver}}" style="margin-left:8px">
                    </div>
                </div>

                <div class="form-group">
                    <label class="col-lg-4 control-label" data-toggle="tooltip" title="{{Autres defines de dev/debug}}">{{Defines}} : </label>
                    <div class="col-lg-5">
                    <?php if (isset($dbgConfig['defines'])) {
                        $dbgDefines = implode(" ", $dbgConfig['defines']);
                        echo '<input type="text" id="idDefines" title="Defines (ex: Tcharp38)" style="width:400px" value="'.$dbgDefines.'">';
                    } else
                        echo '<input type="text" id="idDefines" title="Defines (ex: Tcharp38)" style="width:400px">';
                    ?>
                    <input type="button" onclick="saveDbgChanges()" value="{{Sauver}}" style="margin-left:8px">
                    </div>
                </div>
            <?php } ?>
        </div>
    </fieldset>
</form>

<script>

    function showMoreGateways() {
        console.log("showMoreGateways(), lastDisplayedG="+lastDisplayedG);
        lastDisplayedG++;
        $("#idGtwGroup"+lastDisplayedG).show();
        if ((lastDisplayedG * 2) >= maxGateways)
            $("#idshowMoreGatewaysB").hide();
        $("#idshowLessGatewaysB").show();
    }

    function showLessGateways() {
        console.log("showLessGateways(), lastDisplayedG="+lastDisplayedG);
        $("#idGtwGroup"+lastDisplayedG).hide();
        lastDisplayedG--;
        $("#idshowMoreGatewaysB").show();
        if (lastDisplayedG == 1) {
            $("#idshowLessGatewaysB").hide();
        }
    }

    /* Called when gateway type (zigate, ezsp) is changed */
    function gtwTypeChanged(gtwId) {
        let gtwType = $("#idSelGtwType" + gtwId).val();
        console.log("gtwTypeChanged(gtwId="+gtwId+") => type="+gtwType);

        let zigateSubType = document.getElementById("idZigateSubType"+gtwId);
        let ezspSubType = document.getElementById("idEzspSubType"+gtwId);
        if (gtwType == 'zigate') {
            $("#idZigateSubType"+gtwId).show();
            zigateSubType.classList.add("configKey");

            $("#idEzspSubType"+gtwId).hide();
            ezspSubType.classList.remove("configKey");
        } else {
            $("#idEzspSubType"+gtwId).show();
            ezspSubType.classList.add("configKey");

            $("#idZigateSubType"+gtwId).hide();
            zigateSubType.classList.remove("configKey");
        }
    }

    /* Called when gateway sub type (USB, WIFI, PI, DIN) is changed */
    function gtwSubTypeChanged(gtwId) {
        console.log("gtwSubTypeChanged(gtwId="+gtwId+")");
        let gtwType = $("#idSelGtwType" + gtwId).val();

        allowSelSP = true; // Serial port selection ALLOWED by default
        allowWifiAddr = false; // Wifi addr disallowed by default
        allowReadFwV = false; // Read FW version
        allowUpdFw = false; // Update FW disallowed by default

        if (gtwType == "zigate") {
            var gtwSubType = $("#idZigateSubType" + gtwId).val();
            console.log('Gtw '+gtwId+' ('+gtwType+') sub type changed to "'+gtwSubType+'"');

            var idSelSP = document.querySelector('#idSelSP'+gtwId);
            // var idCheckSP = document.querySelector('#idCheckSP' + gtwId);
            var idFW = document.querySelector('#idFW' + gtwId);
            // var idupdateZigateFw = document.querySelector('#idupdateZigateFw' + gtwId);
            var idWifiAddr = document.querySelector('#idWifiAddr'+gtwId);
            // var idCheckWifi = document.querySelector('#idCheckWifi' + gtwId);

            // Default: Type USBv1 => SelSP allowed, WifiAddr disallowed
            idSelSP.removeAttribute('disabled'); // Serial port selection allowed by default
            idWifiAddr.setAttribute('disabled', true); // Wifi addr disallowed by default
            $("#idUpdFw"+gtwId).hide(); // Update FW disallowed by default

            if (gtwSubType == "WIFI") {
                $("#idSelSP"+gtwId).val(js_wifiLink+gtwId);
                checkSocatInstallation();
            } else { // USB, PI or DIN
                if ((gtwSubType == "PI") || (gtwSubType == "PIv2")) {
                    // $("#idWiringPi"+gtwId).show();
                    let zgGpioLib = $("#idGpioLib").val();
                    if (zgGpioLib == "WiringPi")
                        checkWiringPi(); // Force WiringPi check
                    else
                        checkPiGpio();
                }
                //     $("#idUpdFw"+gtwId).show();
                // } else if (gtwSubType == "DIN") {
                //     $("#idUpdFw"+gtwId).show();
                // }
            }

            switch (gtwSubType) {
            case "USB":
                allowReadFwV = true;
                break;
            case "USBv2":
                allowReadFwV = true;
                break;
            case "PI":
                allowReadFwV = true;
                allowUpdFw = true;
                break;
            case "PIv2":
                allowReadFwV = true;
                allowUpdFw = true;
                break;
            case "WIFI":
                allowSelSP = false;
                allowWifiAddr = true;
                break;
            case "DIN":
                allowReadFwV = true;
                allowUpdFw = true;
                break;
            case "DINv2":
                allowReadFwV = true;
                break;
            }
            // elmFwVersion = document.querySelector('input[abGtwId="' + gtwId + '"][abCmdLogicId="FW-Version"]');
            // fwVersion = elmFwVersion.value;
            // checkZigateTypeVsFw(gtwId, fwVersion);
        } else {
            var gtwSubType = $("#idEzspSubType" + gtwId).val();
            console.log('Gtw '+gtwId+' ('+gtwType+') sub type changed to "'+gtwSubType+'"');
        }

        if (allowSelSP == false)
            idSelSP.setAttribute('disabled', true);
        if (allowWifiAddr)
            idWifiAddr.removeAttribute('disabled');
        if (allowReadFwV) {
            $("#idReadFwB"+gtwId).show();
            $("#idCommTest"+gtwId).show();
        } else {
            $("#idReadFwB"+gtwId).hide();
            $("#idCommTest"+gtwId).hide();
        }
        if (allowUpdFw) {
            $("#idUpdFw"+gtwId).show();
            buildFwList(gtwId, gtwType, gtwSubType);
        }
    }

    function checkSocatInstallation() {
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'checkSocat',
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                bootbox.alert("ERREUR 'checkSocat' !<br>Votre installation semble corrompue.");
            },
            success: function (res) {
                if (res.result == 0) {
                    // $('.socatStatus').empty().append('<span class="label label-success" style="font-size:1em;">OK</span>');
                    document.getElementById("idSocatStatus").value = "OK";
                } else {
                    // $('.socatStatus').empty().append('<span class="label label-danger" style="font-size:1em;">NOK</span>');
                    document.getElementById("idSocatStatus").value = "NOK";
                }
            }
        });
    }

    function checkWiringPi() {
        if (window.checkWiringPiOngoing)
            return;
        window.checkWiringPiOngoing = true;

        console.log("checkWiringPi()");
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'checkWiringPi',
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                bootbox.alert("ERREUR 'checkWiringPi' !<br>Votre installation semble corrompue.");
                window.checkWiringPiOngoing = false;
            },
            success: function (res) {
                if (res.result == 0) {
                    // $('.WiringPiStatus').empty().append('<span class="label label-success" style="font-size:1em;">OK</span>');
                    document.getElementById("idWiringPiStatus").value = "OK";
                } else {
                    // $('.WiringPiStatus').empty().append('<span class="label label-danger" style="font-size:1em;">NOK</span>');
                    document.getElementById("idWiringPiStatus").value = "NOK";
                }
                window.checkWiringPiOngoing = false;
            }
        });
    }

    function checkPiGpio() {
        if (window.checkPiGpioOngoing)
            return;
        window.checkPiGpioOngoing = true;

        console.log("checkPiGpio()");
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'checkPiGpio',
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                bootbox.alert("ERREUR 'checkPiGpio' !<br>Votre installation semble corrompue.");
                window.checkPiGpioOngoing = false;
            },
            success: function (res) {
                if (res.result == 0) {
                    // $('.WiringPiStatus').empty().append('<span class="label label-success" style="font-size:1em;">OK</span>');
                    document.getElementById("idPiGpioStatus").value = "OK";
                } else {
                    // $('.WiringPiStatus').empty().append('<span class="label label-danger" style="font-size:1em;">NOK</span>');
                    document.getElementById("idPiGpioStatus").value = "NOK";
                }
                window.checkPiGpioOngoing = false;
            }
        });
    }

    /* Called when serial port test button is pressed */
    function checkSerialPort(gtwId) {
        console.log("checkSerialPort(gtwId=" + gtwId + ")");
        /* Note. Onclick seems still active even if button is disabled (wifi case) */
        // var idCheckSP = document.querySelector('#idCheckSP'+zgId);
        // if (idCheckSP.getAttribute('disabled') != null) {
        //     console.log("=> DISABLED");
        //     return;
        // }
        let gtwType = $("#idSelGtwType" + gtwId).val();
        if (gtwType == 'zigate')
            gtwSubType = $("#idZigateSubType" + gtwId).val();
        else
            gtwSubType = $("#idEzspSubType" + gtwId).val();

        $.showLoading()
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'checkTTY',
                zgport: $("#idSelSP" + gtwId).val(),
                zgtype: gtwSubType,
                zgGpioLib: $("#idGpioLib").val(),
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                $.hideLoading()
                bootbox.alert("ERREUR 'checkSerialPort' !<br>Votre installation semble corrompue.");
            },
            success: function (json_res) {
                $.hideLoading()
                res = JSON.parse(json_res.result);
                if (res.status == 0) {
                    fw = res.fw;
                    console.log("FW="+fw)
                    $('.serialPortStatus' + gtwId).empty().append('<span class="label label-success" style="font-size:1em;">OK</span>');
                    // $('#idFwVersion'+gtwId).empty().append('<span class="label label-success" style="font-size:1em;">'+fw+'</span>');
                    // document.getElementById("idFwVersion"+gtwId).value = fw; // Updated by updateInfoCmd
                } else {
                    $('.serialPortStatus' + gtwId).empty().append('<span class="label label-danger" style="font-size:1em;">NOK</span>');
                }
            }
        });
    }

    // Build available firmwares drop-down list
    function buildFwList(gtwId, gtwType, gtwSubType) {

        console.log("buildFwList("+gtwId+","+gtwType+","+gtwSubType+")");

        let fwList = document.getElementById("idFW"+gtwId);
        // Clear current list
        fwList.innerHTML = "";
        if (gtwType == "zigate") {
            if ((gtwSubType == "PI") || (gtwSubType == "DIN")) {
                list = js_fwListZgV1;
                defaultFw = "AB01-0000-opdm";
            } else { // Assuming PIv2 or DINv2
                list = js_fwListZgV2;
                defaultFw = "0005-0324-opdm";
            }

            console.log("list=", list);
            idx = 0;
            for (const [fwName, fwVers] of Object.entries(list)) {
                // console.log(`${fwName}: ${fwVers}`);
                const opt = document.createElement("option");
                opt.value = fwName;
                opt.text = fwVers;
                fwList.appendChild(opt);

                if (fwVers == defaultFw)
                    fwList.selectedIndex = idx;
                idx++;
            }
        } else {
            console.log("Unsupported gtw type " + gtwType);
            return;
        }
    }

    /* Called when FW update button is pressed */
    function updateZigateFw(gtwId) {

        console.log("updateZigateFw(gtwId="+gtwId+")");
        /* Note. Onclick seems still active even if button is disabled (wifi case) */
        // var idCheckSP = document.querySelector('#idCheckSP' + zgId);
        // if (idCheckSP.getAttribute('disabled') != null) {
        //     console.log("=> DISABLED");
        //     return;
        // }
        let zgType = $("#idZigateSubType"+gtwId).val();
        if ((zgType != "PI") && (zgType != "PIv2") && (zgType != "DIN")) {
            console.log("=> Neither PI/PIv2 nor DIN type. UNEXPECTED !");
            return;
        }

        let zgFW = $("#idFW"+gtwId).val();
        if (zgFW == "CUSTOM") {
            uploadCustomFw().then(response => updateZigateFw2(gtwId, zgType, "/tmp/jeedom/Abeille/" + response), error => console.log("uploadCustomFw() ERROR", error));
        } else
            updateZigateFw2(gtwId, zgType, zgFW);
    }

    // Update FW
    function updateZigateFw2(zgId, zgType, zgFW) {

        let zgPort = $("#idSelSP"+zgId).val();
        let zgGpioLib = $("#idGpioLib").val();
        let curFw = document.getElementById("idFwVersion"+zgId).value;
        console.log("updateZigateFw2("+zgId+", "+zgType+", "+zgFW+"): curFw="+curFw);

        msg = '{{Vous êtes sur le point de mettre à jour le firmware de la Zigate}}';
        msg += '<br> - {{Type}}    : '+zgType;
        msg += '<br> - {{Port}}    : '+zgPort;
        msg += '<br> - {{Lib GPIO}}: '+zgGpioLib;
        msg += '<br> - {{Ancien firmware}}: '+curFw;
        msg += '<br> - {{Nouveau firmware}}: '+zgFW+'<br><br>';
        erasePdm = false;

        // Current FW type ?
        let curIsLegacy = false; // Assuming OPDM
        if (curFw != '') {
            // Format XXXX-YYYY: where
            // Offical FW => XXXX=0003 (Zigate v1, legacy), 0004 (Zigate v1, OPDM), ou 0005 (Zigate v2, OPDM)
            // Abeille FW => AB01=Zigate v1, OPDM
            major = curFw.substr(0, 4);
            console.log("major=", major);
            if (major == '0003')
                curIsLegacy = true;
        }

        // New FW type ?
        let newIsOpdm = false;
        if ((zgFW.indexOf("opdm") != -1) || (zgFW.indexOf("AB01-") != -1))
            newIsOpdm = true;

        if (curIsLegacy) {
            if (newIsOpdm) {
                msg += "{{Vous allez passer d'une version 'legacy' à 'OPDM'. La table des équipements connus de la Zigate doit être éffacée et vous allez devoir faire une réassocitaion complète.}}<br><br>";
                msg += '{{Etes vous sur de vouloir continuer ?}}';
                erasePdm = true;
            } else
                msg += '{{Attention !! La version Optimized PDM est FORTEMENT recommandée}}.<br><br>';
        } else {
            if (newIsOpdm == false) {
                msg += "{{Passer d'une version 'OPDM' vers 'legacy' n'est PAS recommandé !}}<br><br>";
                if ((typeof js_dbgDeveloperMode == 'undefined')) {
                    msg += "{{Opération interdite.}}<br><br>";
                    bootbox.confirm(msg, function (result) {});
                    return;
                } else {
                    msg += "{{Mode DEV: Opération autorisée mais ATTENTION !}}<br><br>";
                }
            }
        }
        bootbox.confirm(msg, function (result) {
            if (result) {
                $('#md_modal2').dialog({title: "{{Mise-à-jour du FW de la Zigate}}"});
                url = 'index.php?v=d&plugin=Abeille&modal=AbeilleConfigPage.modal&cmd=updateFw&zgType=\"'+zgType+'\"&zgPort=\"'+zgPort+'\"&zgGpioLib=\"'+zgGpioLib+'\"&fwFile=\"'+zgFW+'\"';
                if (erasePdm)
                    url += '&erasePdm=true&zgId='+zgId;
                $('#md_modal2').load(url).dialog('open');
            }
        });
    }

    // Select & upload custom firmware
    function uploadCustomFw() {

        console.log("uploadCustomFw()");
        return new Promise((resolve, reject) => {
            var input = document.createElement('input');
            input.type = 'file';
            input.accept = '.bin';
            // TODO: How to detect file selector is closed ?
            input.onchange = e => {

                var file = e.target.files[0];
                // file.name = the file's name including extension
                // file.size = the size in bytes
                // file.type = file type ex. 'application/pdf'
                console.log("file=", file);

                var formData = new FormData();
                formData.append("file", file);
                formData.append("destDir", "/tmp/jeedom/Abeille"); // Temp (non persistent) directory
                // formData.append("destName", "Level0.png");

                var xhr = new XMLHttpRequest();
                xhr.open("POST", "plugins/Abeille/core/php/AbeilleUpload.php", true);
                xhr.onload = function (oEvent) {
                    console.log("oEvent=", oEvent);
                    if (xhr.status != 200) {
                        console.log("Error " + xhr.status + " occurred when trying to upload your file.");
                        reject();
                    } else {
                        console.log(file.name + " uploaded !");
                        resolve(file.name);
                    }
                };
                xhr.send(formData);
            }
            input.click();
        });
    }

    function installTTY() {
        var msg = '{{Vous êtes sur le point de tenter de libérer le port TTY.';
        msg += '<br>Cette procédure pourrait supprimer la console si attachée à ce port.'
        msg += '<br><br>Voulez vous continuer ?}}'
        bootbox.confirm(msg, function (result) {
            if (result) {
                $('#md_modal2').dialog({title: "{{Libération TTY}}"});
                $('#md_modal2').load('index.php?v=d&plugin=Abeille&modal=installTTY.abeille').dialog('open');
            }
        });
    }

    function gtwStatusChanged(gtwId) {
        let enabled = $("#idSelGtwStatus"+gtwId).val();
        console.log("gtwStatusChanged("+gtwId+"), enabled="+enabled);

        // TODO: Color change DOES NOT work
        // const select = document.getElementById("idSelGtwStatus"+gtwId);
        // select.classList.remove("abStyle-enabled", "abStyle-disabled");
        // if (enabled == "Y")
        //     select.classList.add("abStyle-enabled");
        // else
        //     select.classList.add("abStyle-disabled");
    }

    /* Verify Abeille's integrity using 'Abeille.md5' file. */
    function checkIntegrity() {
        console.log("checkIntegrity()");

        $.showLoading()
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'checkIntegrity'
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                $.hideLoading()
                bootbox.alert("ERREUR 'checkIntegrity' !<br>Votre installation semble corrompue.<br>"+error);
            },
            success: function (json_res) {
                $res = JSON.parse(json_res.result);
                if ($res.status == true) {
                    $('.integrityStatus').empty().append('<span class="label label-success" style="font-size:1em;">OK</span>');
                    var cleanUpB = document.querySelector('#idCleanUpB');
                    cleanUpB.removeAttribute('disabled');
                } else {
                    $('.integrityStatus').empty().append('<span class="label label-danger" style="font-size:1em;">NOK</span>');
                }
                $.hideLoading()
            }
        });
    }

    /* Developers mode only: Called when 'developer mode' must be enabled or disabled.
    This means creating or deleting "tmp/debug.json" file. */
    function xableDevMode(enable) {

        console.log("xableDevMode(enable="+enable+")");
        if (enable == 1) {
            /* Enable developer mode by creating debug.json then restart */
            var action = 'writeDbgConfig';
        } else {
            var action = 'deleteDbgConfig';
        }

        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/AbeilleDbg.ajax.php',
            data: {
                action: action,
                dbgConfig: '{}' // Empty JSON
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                bootbox.alert("ERREUR '"+action+"' !<br>status="+status+"<br>error="+error);
            },
            success: function (response) {
                console.log(response);
                res = JSON.parse(response.result);
                if (res.status != 0) {
                    var msg = "ERREUR ! Qqch s'est mal passé.\n"+res.error;
                    alert(msg);
                } else
                    window.location.reload();
            }
        });
    }

    /* For developer mode. Called to save debug config change in 'tmp/debug.json'. */
    function saveDbgChanges() {
        console.log("saveDbgChanges()");

        /* Get current config */
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/AbeilleDbg.ajax.php',
            data: {
                action: 'readDbgConfig'
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                bootbox.alert("ERREUR 'readDbgConfig' !<br>status="+status+"<br>error="+error);
            },
            success: function (response) {
                console.log("response=", response);
                result = JSON.parse(response.result);
                if (result.status != 0) {
                    var msg = "ERREUR ! Qqch s'est mal passé.\n"+res.error;
                    alert(msg);
                    return;
                }

                /* Update config */
                console.log("typeof result.config="+typeof(result.config));
                dbgConfig = JSON.parse(result.config);
                console.log("dbgConfig=", dbgConfig);
                // console.log("typeof dbgConfig="+typeof(dbgConfig));
                if (typeof(dbgConfig) != 'object') {
                    console.log("ERROR: dbgConfig is not object => correcting");
                    dbgConfig = {};
                }

                var dbgParserDisableList = document.getElementById('idParserLog').value;
                console.log("dbgParserDisableList="+dbgParserDisableList);
                if (dbgParserDisableList != "") {
                    var dbgParserLog = [];
                    var res = dbgParserDisableList.split(" ");
                    res.forEach(function(value) {
                        console.log("value="+value);
                        dbgParserLog.push(value);
                    });
                    dbgConfig["dbgParserLog"] = dbgParserLog;
                } else
                    dbgConfig["dbgParserLog"] = [];

                var dbgDefinesList = document.getElementById('idDefines').value;
                console.log("dbgDefinesList="+dbgDefinesList);
                if (dbgDefinesList != "") {
                    var dbgDefines = [];
                    var res = dbgDefinesList.split(" ");
                    res.forEach(function(value) {
                        console.log("Define-value="+value);
                        dbgDefines.push(value);
                    });
                    dbgConfig["defines"] = dbgDefines;
                } else
                    dbgConfig["defines"] = [];

                /* Save config */
                console.log("New dbgConfig=", dbgConfig);
                jsonConfig = JSON.stringify(dbgConfig, null, 4);
                $.ajax({
                    type: 'POST',
                    url: 'plugins/Abeille/core/ajax/AbeilleDbg.ajax.php',
                    data: {
                        action: 'writeDbgConfig',
                        dbgConfig: jsonConfig
                    },
                    dataType: 'json',
                    global: false,
                    error: function (request, status, error) {
                        bootbox.alert("ERREUR 'writeDbgConfig' !<br>status="+status+"<br>error="+error);
                    },
                    success: function (json_res) {
                        console.log(json_res);
                        res = JSON.parse(json_res.result);
                        if (res.status != 0) {
                            var msg = "ERREUR ! Qqch s'est mal passé.\n"+res.error;
                            alert(msg);
                            return;
                        } else {
                            // TODO: Restart daemons
                            window.location.reload();
                        }
                    }
                });
            }
        });
    }

    /* Cleanup Abeille plugin removing files no longer required.
       This is based on "Abeille.md5" reference file.
       WARNING: To be sure that MD5 file is aligned with current content, integrity check must return SUCCESS. */
    function cleanUp() {
        console.log("cleanUp() button click")

        $.showLoading()
        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'doPostUpdateCleanup',
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                $.hideLoading()
                bootbox.alert("ERREUR 'doPostUpdateCleanup' !<br>Votre installation semble corrompue.");
            },
            success: function (json_res) {
                $.hideLoading()
                console.log(json_res);
            }
        });
    }

    // Called when Abeille plugin config has been saved (button 'bt_savePluginConfig')
    // It is also called on daemon (re)start request (button 'bt_startDeamon button').
    function Abeille_postSaveConfiguration() {
        console.log("Abeille_postSaveConfiguration()");

        $.ajax({
            type: 'POST',
            url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            data: {
                action: 'getConfig'
            },
            dataType: 'json',
            global: false,
            error: function (request, status, error) {
                console.log("Ajax error: status=", status);
            },
            success: function (json_res) {
                // console.log("json_res=", json_res);
                res = JSON.parse(json_res.result);
                // Assuming status 0
                config = JSON.parse(res.config);
                // console.log("config=", config);

                errors = '';
                for (gtwId = 1; gtwId < js_maxGateways; gtwId++) {
                    if (config['ab::gtwEnabled'+gtwId] != 'Y')
                        continue; // Disabled

                    gtwType = config['ab::gtwType'+gtwId];
                    gtwSubType = config['ab::gtwSubType'+gtwId];
                    // console.log("gtwType "+gtwId+" subType "+gtwSubType);

                    if (gtwType == "zigate") {
                        if (gtwSubType == 'WIFI') {
                            if (config['ab::gtwIpAddr'+gtwId] == '') {
                                errors += "Zigate "+gtwId+": {{- Adresse IP manquante}}";
                            }
                        }
                    } else { // gtwType == "ezsp"

                    }
                    // TODO: Check type choice vs FW version
                }
                if (errors != '')
                    window.alert(errors);
                else {
                    console.log("buttonStartDaemonEvent=" + buttonStartDaemonEvent);
                    if (buttonStartDaemonEvent == 1) {
                        buttonStartDaemonEvent = 0;
                        return; // Config save triggered by button start deamon
                    }
                    // Restart daemons if already running
                    $.ajax({
                        type: 'POST',
                        url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
                        data: {
                            action: 'getRunningDaemons',
                        },
                        dataType: 'json',
                        global: false,
                        success: function (json_res) {
                            // console.log(json_res);
                            res = JSON.parse(json_res.result);
                            deamons = res.daemons;
                            running = deamons.runningNb;
                            if (running > 0) {
                                // TODO: If Abeille_postSaveConfiguration trigger = config save button then daemons must be relaunched
                                // TODO: If Abeille_postSaveConfiguration trigger = deamon (re)start button then DO NOT relanch daemons has it is done by Jeedom process
                                console.log(running+" daemons running => Restarting all");
                                $.ajax({
                                    type: 'POST',
                                    url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
                                    data: {
                                        action: 'restartDaemons',
                                    }
                                });
                            }
                        }
                    });
                }
            }
        });
    }

    /* Check if Zigate type matches FW version.
       FW 0005-xxxx => Zigate v2
       FW 0003-xxxx/0004-xxxx/AB01-xxxx => Zigate v1 */
    function checkZigateTypeVsFw(gtwId, fwVersion) {
        console.log("checkZigateTypeVsFw(Gtw=" + gtwId + ", FW=" + fwVersion + ")");
        if (fwVersion == "")
            return;

        subType = js_gateways[gtwId]['subType'];
        newSubType = "";
        if (fwVersion.substr(0, 4) == "0005") {
            zgVersion = 2;
            if (subType == "PI")
                newSubType = "PIv2";
            else if (subType == "USB")
                newSubType = "USBv2";
            else if (subType == "DIN")
                newSubType = "DINv2";
        } else {
            zgVersion = 1;
            if (subType == "PIv2")
                newSubType = "PI";
            else if (subType == "USBv2")
                newSubType = "USB";
            else if (subType == "DINv2")
                newSubType = "DIN";
        }
        if (newSubType == "")
            console.log("Zigate " + gtwId + " is a V" + zgVersion + " (FW " + fwVersion + ") => sub-type " + subType + " ok");
        else {
            console.log("Zigate " + gtwId + " is a V" + zgVersion + " (FW " + fwVersion + ") => sub-type " + subType + " ERROR (should be " + newSubType + ")");
            msg = "La Zigate " + gtwId + " est une v" + zgVersion + ". Type '" + subType + "' incorrect.";
            $('#div_alert').showAlert({message: msg, level: 'danger'});
        }
    }

    /* This function is called each time a corresponding info cmd has a value update.
       Reminder: jeedom.cmd.update[cmdId] = updateInfoCmd() */
    function updateInfoCmd(_options) {
        cmdId = _options.cmd_id;
        value = _options.display_value;
        console.log("updateInfoCmd(cmdId=" + cmdId + ", val=" + value + ")");
        elm = document.querySelector('[abCmdId="' + cmdId + '"]');
        if (elm == null) {
            console.log("ERROR: Cannot find elm 'abCmdId=" + cmdId + "'");
            return;
        }
        console.log("  elm=", elm);
        if (true /*$isInput*/) elm.value = value;
        else elm.textContent = value; // Not <input>. Assuming <span>

        if (elm.abCmdLogicId == "FW-Version") {
            gtwId = elm.getAttribute("abGtwId");
            checkZigateTypeVsFw(gtwId, value);
        }
    }

    /* Called when Zigbee channel choice has changed */
    function zigbeeChannelChanged(gtwId) {
        let chan = $("#idChanChoice-"+gtwId).val();
        console.log("zigbeeChannelChanged(gtwId=" + gtwId + ", chan=" + chan + ")");

        if (chan == 0)
            mask = 0x7fff800; // All channels = auto
        else
            mask = 1 << chan;
        mask = mask.toString(16);
        // Note: missing leading 0 completed in AbeilleCmdProcess.

        // Request ALL devices to change channel
        // But WARNING.. those who are not RxONWhenIdle may not receive it.
        topic = "CmdAbeille" + gtwId + "/FFFF/mgmtNetworkUpdateReq";
        payload = "scanChan=" + mask + "&scanDuration=FE";
        sendToZigate(topic, payload);

        topic = "CmdAbeille" + gtwId + "/0000/zgSetChannelMask";
        payload = "mask=" + mask;
        sendToZigate(topic, payload);

        // Read back current channel
        topic = "CmdAbeille" + gtwId + "/0000/zgGetNetworkStatus";
        sendToZigate(topic, "");

        config = new Object();
        config["ab::gtwChan" + gtwId] = chan;
        console.log("config=", config);
        saveConfig(config);
    }

    function sendToZigate(topic, payload) {
        $.ajax({
            type: "POST",
            url: "plugins/Abeille/core/ajax/AbeilleZigate.ajax.php",
            data: {
                action: "sendMsgToCmd",
                topic: topic,
                payload: payload,
            },
            dataType: "json",
            global: false,
            error: function (request, status, error) {
                bootbox.alert(
                    "ERREUR 'sendMsgToCmd' !<br>Votre installation semble corrompue.",
                );
            },
            success: function (json_res) {
                res = JSON.parse(json_res.result);
                console.log("status=" + res.status);
                if (res.status != 0) console.log("error=" + res.error);
            },
        });
    }

    /* Save given Abeille config (=> 'config' DB) */
    function saveConfig(config) {
        console.log("saveConfig(): config=", config);

        $.ajax({
            type: "POST",
            url: "plugins/Abeille/core/ajax/Abeille.ajax.php",
            data: {
                action: "saveConfig",
                config: JSON.stringify(config),
            },
            dataType: "json",
            global: false,
            success: function (json_res) {},
        });
    }

    // throw new Error("Arrêt forcé ici.");
    // console.log("J suis ici mais je ne devrais pas y etre.");

    $("#idAdvOptions").hide();

    // Install a way to monitor log level change
    abConfig = {};
    abConfig.logSaveWrapper = function () {
        btSave = $('#bt_savePluginLogConfig');
        if (!btSave.hasClass('ab::logLev')) { // Avoid multiple declaration of the event on the button
            btSave.addClass('ab::logLev');
            btSave.on('click', function() {

                console.log("Restarting daemons");
                $.ajax({
                    type: 'POST',
                    url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
                    data: {
                        action: 'restartDaemons',
                    }
                });
            });
        };
    }

    // Wrap Log Save button
    abConfig.logSaveWrapper();

    // Catching button 'bt_startDeamon' event
    // Purpose: To restart daemons automatically on config save but don't restart TWICE on 'bt_startDeamon' click.
    buttonStartDaemonEvent = 0;
    $('body').off('click', '.bt_startDeamon').on('click', '.bt_startDeamon', function() {
        console.log("bt_startDeamon event (saved=" + buttonStartDaemonEvent + ")");
        buttonStartDaemonEvent = 1;
    });

    $('#idUpdateCheckShowHide').on('click', function () {
        var Label = document.getElementById("idUpdateCheckShowHide").innerText;
        console.log("idUpdateCheckShowHide click: Label=" + Label);
        if (Label == "{{Afficher}}") {
            document.getElementById("idUpdateCheckShowHide").innerText = "{{Cacher}}";
            document.getElementById("idUpdateCheckShowHide").className = "btn btn-danger";
            $("#UpdateCheck").show();
        } else {
            document.getElementById("idUpdateCheckShowHide").innerText = "{{Afficher}}";
            document.getElementById("idUpdateCheckShowHide").className = "btn btn-success";
            $("#UpdateCheck").hide();
        }
    });

    $('#idAdvOptionsShowHide').on('click', function () {
        var Label = document.getElementById("idAdvOptionsShowHide").innerText;
        console.log("idAdvOptionsShowHide click: Label=" + Label);
        if (Label == "{{Afficher}}") {
            document.getElementById("idAdvOptionsShowHide").innerText = "{{Cacher}}";
            document.getElementById("idAdvOptionsShowHide").className = "btn btn-danger";
            $("#idAdvOptions").show();
        } else {
            document.getElementById("idAdvOptionsShowHide").innerText = "{{Afficher}}";
            document.getElementById("idAdvOptionsShowHide").className = "btn btn-success";
            $("#idAdvOptions").hide();
        }
    });

    $('#bt_installWiringPi').on('click', function() {
        msg = "{{Vous êtes sur le point d installer le package 'WiringPi' pour le contrôle d'une PiZigate}}<br>";
        msg += "{{Cela peut provoquer des conflits avec d'autres gestionnaires de GPIO}}<br><br>";
        msg += "{{Voulez vous continuer ?}}";
        bootbox.confirm(msg, function (result) {
            if (result) {
                $('#md_modal2').dialog({title: "{{Installation de WiringPi}}"});
                $('#md_modal2').load('index.php?v=d&plugin=Abeille&modal=AbeilleInstallPackage.modal&package=WiringPi').dialog('open');
            }
        });
    })

    $('#bt_installPiGpio').on('click', function() {
        msg = "{{Vous êtes sur le point d installer le package 'PiGpio' pour le contrôle d'une PiZigate}}<br>";
        msg += "{{Cela peut provoquer des conflits avec d'autres gestionnaires de GPIO}}<br><br>";
        msg += "{{Voulez vous continuer ?}}";
        bootbox.confirm(msg, function (result) {
            if (result) {
                $('#md_modal2').dialog({title: "{{Installation de PiGpio}}"});
                $('#md_modal2').load('index.php?v=d&plugin=Abeille&modal=AbeilleInstallPackage.modal&package=PiGpio').dialog('open');
            }
        });
    })

    $('#bt_installSocat').on('click',function(){
        msg = "{{Vous êtes sur le point d installer le package 'socat' pour le contrôle d'une Zigate WIFI}}<br><br>";
        msg += "{{Voulez vous continuer ?}}";
        bootbox.confirm(msg, function (result) {
            if (result) {
                $('#md_modal2').dialog({title: "{{Installation de socat}}"});
                $('#md_modal2').load('index.php?v=d&plugin=Abeille&modal=AbeilleInstallPackage.modal&package=socat').dialog('open');
            }
        });
    })

    /* Developers mode only */
    if ((typeof js_dbgDeveloperMode != 'undefined')) {
        console.log("Developer mode");

        /* Branch select changed. Updating button label. */
        $("#idBranch").change(function() {
            var branchName = $("#idBranch").val();
            console.log("Selected branch = '" + branchName + "', current = '" + js_curBranch + "'")
            if (branchName == js_curBranch) {
                document.getElementById("idSwitchBranch").innerText = "Mettre-à-jour";
            } else {
                document.getElementById("idSwitchBranch").innerText = "Basculer";
            }
        });

        $('#idSwitchBranch').on('click', function() {
            var branchName = $("#idBranch").val();
            console.log("switchBranch(branch="+branchName+", current="+js_curBranch+")")
            if (branchName == js_curBranch)
                var updateOnly = "update"
            else
                var updateOnly = ""
            $.ajax({
                type: 'POST',
                url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
                data: {
                    action: 'switchBranch',
                    branch: branchName,
                    updateOnly: updateOnly
                },
                dataType: 'json',
                global: false,
                error: function (request, status, error) {
                    bootbox.alert("ERREUR 'switchBranch' !<br>Votre installation semble corrompue.");
                },
                success: function (json_res) {
                }
            });

            /* Returns: 1=completed, else 0 */
            // function checkCompletion() {
            //     console.log("checkCompletion()");
            //     $.ajax({
            //         type: 'POST',
            //         url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
            //         data: {
            //             action: 'fileExists',
            //             path: 'tmp/switchBranch.done'
            //         },
            //         dataType: 'json',
            //         global: false,
            //         error: function (request, status, error) {
            //             console.log("checkCompletion() => ERROR");
            //         },
            //         success: function (json_res) {
            //             console.log("checkCompletion() => SUCCESS");
            //             $res = JSON.parse(json_res.result);
            //             if ($res.status == 0) {
            //                 console.log('File tmp/switchBranch.done exists');
            //                 return 1;
            //             }
            //         }
            //     });
            //     console.log("checkCompletion() => SUCCESS, but not done");
            //     return 0;
            // }

            // function switchSleep(s) {
            //     console.log("switchSleep()");
            //     return new Promise(resolve => setTimeout(resolve, s * 1000));
            // }

            /* Wait until 'switchBranch.done' file exists in 'tmp' */
            // async function waitCompletion() {
            //     console.log("waitCompletion()");
            //     if (checkCompletion())
            //         return 0;
            //     await switchSleep(1);
                // var timeout = 10; // 10s timeout
                // var t;
                // var switchDone = 0;
                // for (t = 0; t < timeout; t++) {
                //     console.log("Before fileExists() t="+t)
                //     $.ajax({
                //         type: 'POST',
                //         url: 'plugins/Abeille/core/ajax/Abeille.ajax.php',
                //         data: {
                //             action: 'fileExists',
                //             path: 'tmp/switchBranch.done'
                //         },
                //         dataType: 'json',
                //         global: false,
                //         error: function (request, status, error) {
                //         },
                //         success: function (json_res) {
                //             $res = JSON.parse(json_res.result);
                //             if ($res.status == 0) {
                //                 console.log('File tmp/switchBranch.done exists');
                //                 switchDone = 1;
                //             }
                //         }
                //     })
                //     .then(() => {
                //         if (switchDone == 1)
                //             return 0;
                //         console.log("dodo 1sec, t="+t);
                //         await switchSleep(1);
                //     });
                // }
            //     return -1;
            // }

            // if (waitCompletion() != 0) {
            //     /* Error */
            //     bootbox.alert("ERREUR 'switchBranch' !<br>Le basculement s'est mal passé.");
            // } else {
            //     document.location.reload(true);
            //     // Note: reload does not reload config page but default page. How to solve ?
            // }
        });
    }

    /* Installing automatic update function for each 'info' cmd to be auto-updated
       This includes for example
        Gateway name (TODO)
        Gateway FW version
        Gateway Zigbee channel (TODO) */
    // TODO: Currently missing initial value when page opens
    auInfoCmds = document.querySelectorAll("[abCmdLogicId]"); // All with attribute named abCmdLogicId=#logicalId#"
    if (auInfoCmds.length != 0) {
        console.log("Installing auto-update functions");
        for (let i = 0; i < auInfoCmds.length; i++) {
            elm = auInfoCmds[i];
            console.log("  elm=", elm);

            gtwId = elm.getAttribute("abGtwId");
            cmdLogicId = elm.getAttribute("abCmdLogicId");
            console.log("  gtwId=" + gtwId + ", cmdLogicId=" + cmdLogicId);

            if (typeof js_gateways[gtwId] == "undefined") {
                // console.log("ERROR: Unknown gateway " + gtwId);
                // Gateway may not be defined so not enabled
                continue;
            }
            if (typeof js_gateways[gtwId]['cmds'] == "undefined") {
                console.log("ERROR: No cmds for gateway " + gtwId);
                continue;
            }
            if (typeof js_gateways[gtwId]['cmds'][cmdLogicId] == "undefined") {
                console.log("ERROR: Unknown cmd '" + cmdLogicId + "' for gateway " + gtwId);
                continue;
            }
            cmdId = js_gateways[gtwId]['cmds'][cmdLogicId]['id'];
            cmdValue = js_gateways[gtwId]['cmds'][cmdLogicId]['value'];
            console.log("  cmdId=" + cmdId + ", cmdValue=" + cmdValue);
            elm.setAttribute('abCmdId', cmdId); // To allow updateInfoCmd() to identify element to update
            elm.value = cmdValue; // Set current value
            jeedom.cmd.update[cmdId] = updateInfoCmd;

            if (cmdLogicId == "FW-Version")
                checkZigateTypeVsFw(gtwId, cmdValue);
        }   
        console.log("  jeedom.cmd.update=", jeedom.cmd.update);
    }

</script>

<!-- This file displays advanced equipment/zigbee infos.
     Included by 'Abeille-Eq-Advanced.php' -->

<hr>

<?php
    if (isset($dbgDeveloperMode)) echo __FILE__;

    function addZgButton($name, $class, $onclick, $onclick2 = "", $leftMargin = true, $title = "") {
        // echo '<a class="btn '.$class.'" style="width:80px" onclick="interrogate(\''.$interrogate.'\')">'.$name.'</a>';
        if ($leftMargin)
            $style = "margin-left:4px; width:80px";
        else
            $style = "width:80px";
        if ($title != "")
            $title = "title=\"{$title}\"";
        echo '<a class="btn '.$class.'" style="'.$style.'" '.$title.' onclick="sendZigate(\''.$onclick.'\', \''.$onclick2.'\')">'.$name.'</a>';
    }

?>

<div class="form-group">
    <div class="col-sm-3"></div>
    <h3 class="col-sm-5" style="text-align:left">{{Zigate}}
        <?php
            addDocButton("Utilisation.html#mode-avance-pour-une-zigate");
        ?>
    </h3>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">Type</label>
    <div class="col-sm-5">
        <input type="text" id="idZgType" value="" title="{{Type de Zigate}}" readonly />
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">{{Version du firmware}}</label>
    <div class="col-sm-5" >
        <input type="text" abCmdLogicId="FW-Version" value="" readonly>
        <?php addZgButton("{{Lire}}", "btn-success", 'getZgVersion'); ?>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">{{Status réseau}}</label>
    <div class="col-sm-5" >
        <input type="text" abCmdLogicId="Network-Status" value="" readonly>
        <?php
            if (isset($dbgDeveloperMode))
                addZgButton("{{Démarrer}}", "btn-warning", 'startNetwork');
        ?>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-3 control-label">
        <label class="">{{Canal Zigbee}}</label>
    </div>
    <div class="col-sm-5">
        <div >
            <input type="text" id="idChannel" abCmdLogicId="Network-Channel" title="{{Canal actuel}}" value="YY" readonly>
            <select id="idZgChan" style="width:80px; margin-left:4px" title="{{Canal Zigbee choisi}}">
                <?php
                for ($i = 11; $i < 27; $i++) {
                    echo '<option value='.$i.'>'.$i.'</option>';
                }
                ?>
            </select>
            <!-- <a class="btn btn-danger" style="margin-left:4px" onclick="sendZigate('setChannel', '')">{{Appliquer}}</a> -->
            <?php addZgButton("{{Appliquer}}", "btn-danger", 'setChannel'); ?>
        </div>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-3 control-label">
        <label class="">{{Mode inclusion}}</label>
    </div>
    <div class="col-sm-5" >
        <input type="text" id="idInclusionMode" abCmdLogicId="permitJoin-Status" value="" readonly>
        <!-- <a class="btn btn-warning" style="margin-left:4px" onclick="sendZigate('setInclusion', 'start')">{{Démarrer}}</a> -->
        <?php addZgButton("{{Démarrer}}", "btn-warning", 'setInclusion', 'start'); ?>
        <!-- <a class="btn btn-warning" style="margin-left:4px" onclick="sendZigate('setInclusion', 'stop')">{{Arrêter}}</a> -->
        <?php addZgButton("{{Arrêter}}", "btn-warning", 'setInclusion', 'stop'); ?>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-3 control-label">
        <label class="">{{Heure Zigate}}</label>
        <!-- <a class="btn btn-primary btn-xs" target="_blank" href="https://kiwihc16.github.io/AbeilleDoc/Radio.html#zigate-channel-selection"><i class="fas fa-book"></i> ?</a> -->
    </div>
    <div class="col-sm-7" >
        <input type="text" id="idZgTime" abCmdLogicId="ZiGate-Time" value="" readonly>
        <!-- <a class="btn btn-default" style="margin-left:4px" onclick="sendZigate('getTime', '')">{{Lire}}</a> -->
        <?php addZgButton("{{Lire}}", "btn-success", 'getTime', ''); ?>
        <!-- <a class="btn btn-warning" onclick="sendZigate('setTime', '')">{{Mettre à l'heure}}</a> -->
        <?php addZgButton("{{Régler}}", "btn-success", 'setTime', ''); ?>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">PAN ID</label>
    <div class="col-sm-5" >
        <input type="text" abCmdLogicId="PAN-ID" value="" readonly>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-3 control-label">
        <label class="">Extended PAN ID</label>
        <!-- <a class="btn btn-primary btn-xs" target="_blank" href="https://kiwihc16.github.io/AbeilleDoc/Radio.html"><i class="fas fa-book"></i> ?</a> -->
    </div>
    <div class="col-sm-5" >
        <input type="text" abCmdLogicId="Ext_PAN-ID" value="">
        <!-- FW >= AB01-0000 required. ExtPanId saved in PDM & used at reset -->
        <?php addZgButton("{{Appliquer}}", "btn-danger", 'forceExtPANId', 'Ext_PAN-ID'); ?>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-3 control-label">
        <label class="">TX power</label>
        <!-- <a class="btn btn-primary btn-xs" target="_blank" href="https://kiwihc16.github.io/AbeilleDoc/Radio.html"><i class="fas fa-book"></i> ?</a> -->
    </div>
    <div class="col-sm-5" >
        <input type="text" abCmdLogicId="ZiGate-Power" value="" readonly>
        <?php addZgButton("{{Lire}}", "btn-success", 'getTXPower', ''); ?>
        <select id="idZgTxPower" style="width:80px; margin-left:4px" title="{{Puissance TX}}">
            <option value=00>{{00/Min}}</option>
            <option value=80 selected>{{80/Défaut}}</option>
            <option value=BF>{{BF/Max}}</option>
        </select>
        <?php addZgButton("{{Appliquer}}", "btn-default", 'setTXPower', ''); ?>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">LED</label>
    <div class="col-sm-5">
        <!-- <a class="btn btn-default" onclick="sendZigate('setLED', 'ON')">ON</a> -->
        <?php addZgButton("{{ON}}", "btn-success", 'setLED', 'ON', false); ?>
        <!-- <a class="btn btn-default" onclick="sendZigate('setLED', 'OFF')">OFF</a> -->
        <?php addZgButton("{{OFF}}", "btn-success", 'setLED', 'OFF'); ?>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">Certification</label>
    <div class="col-sm-5">
        <!-- <a class="btn btn-warning" onclick="sendZigate('setCertif', 'CE')">CE</a> -->
        <?php addZgButton("{{CE}}", "btn-success", 'setCertif', 'CE', false); ?>
        <!-- <a class="btn btn-warning" onclick="sendZigate('setCertif', 'FCC')">FCC</a> -->
        <?php addZgButton("{{FCC}}", "btn-warning", 'setCertif', 'FCC'); ?>
    </div>
</div>

<style>
    .disabled-a {
        pointer-events: none;
    }
</style>

<?php if (isset($dbgDeveloperMode)) { ?>
    <div class="form-group">
        <label class="col-sm-3 control-label">DEV MODE: : {{Mode}}</label>
        <div class="col-sm-5">
            <a class="btn btn-danger disabled-a"  style="width:80px" onclick="sendZigate('setMode', 'Normal')">{{Normal}}</a>
            <a class="btn btn-danger" style="width:80px; margin-left:4px" onclick="sendZigate('setMode', 'Hybride')">{{Hybride}}</a>
            <a class="btn btn-success" style="width:80px; margin-left:4px" onclick="sendZigate('setMode', 'Raw')">{{Brut}}</a>
        </div>
    </div>
<?php } ?>

<div class="form-group">
    <label class="col-sm-3 control-label">{{Reset SW}}</label>
    <div class="col-sm-5">
        <?php addZgButton("{{Reset}}", "btn-warning", 'zgSoftReset', '', false, "{{Reset SW (Commande 0011)}}"); ?>
    </div>
</div>

<!-- HW reset => Must be visible only if type PI v1/v2 -->
<div class="form-group" id="idAdvResetHw" style="display:none;">
    <label class="col-sm-3 control-label">{{Reset HW}}</label>
    <div class="col-sm-5">
        <a class="btn btn-warning" style="width:80px" onclick="resetPiZigate()" title="{{Reset HW de la PiZigate}}">{{Reset}}</a>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">{{Effacement PDM}}</label>
    <div class="col-sm-5">
        <a class="btn btn-danger" style="width:80px" onclick="sendZigate('zgErasePdm', '')" title="{{Efface la PDM. Tous les équipements devront être réinclus}}">{{Effacer}}</a>
    </div>
</div>

<div class="form-group">
    <label class="col-sm-3 control-label">Get devices list (0015)</label>
    <div class="col-sm-5">
        <a class="btn btn-success" style="width:80px" onclick="sendZigate('zgGetDevicesList', '')" title="{{Cmd 0015/get devices list}}">{{Interroger}}</a>
    </div>
</div>

<!-- Commands available with Abeille's specific FW (version 'ABxxyyyy') >= AB01-0000 -->
<div ifFwGt=0xAB010000 style="display: none">
    <div class="form-group">
        <label class="col-sm-3 control-label">{{Sauvegarde PDM}} (AB00/AB01)</label>
        <div class="col-sm-5">
            <a class="btn btn-success" style="width:80px" onclick="sendZigate('zgDumpPdm', '')" title="{{Sauvegarde le contenu PDM de la Zigate}}">{{Sauver}}</a>
            <a class="btn btn-success btn-sm" onclick="downloadPdm()"><i class="fas fa-cloud-download-alt"></i> {{Télécharger}}</a>
        </div>
    </div>
</div>

<!-- Commands available with Abeille's specific FW (version 'ABxxyyyy') >= AB01-0001 -->
<div ifFwGt=0xAB010001 style="display: none">
    <div class="form-group">
        <label class="col-sm-3 control-label">Get PDM infos (AB05)</label>
        <div class="col-sm-5">
            <a class="btn btn-success" style="width:80px" onclick="sendZigate('zgAB05', '')" title="{{Cmd AB05}}">{{Interroger}}</a>
        </div>
    </div>
    <div class="form-group">
        <label class="col-sm-3 control-label">Dump EEPROM (AB06/AB07)</label>
        <div class="col-sm-5">
            <a class="btn btn-success" style="width:80px" onclick="sendZigate('zgAB06', '')" title="{{Cmd AB06}}">{{Interroger}}</a>
            <input id="idDEIdx" title="{{Segment index (Décimal: 0 to 63)}}" value="" style="width:30px; margin-left: 4px" />
        </div>
    </div>
    <div class="form-group">
        <label class="col-sm-3 control-label">Get max PDM entries (AB08/AB09)</label>
        <div class="col-sm-5">
            <a class="btn btn-success" style="width:80px" onclick="sendZigate('zgAB08', '')" title="{{Cmd AB08}}">{{Interroger}}</a>
            <input id="idPdmId" title="{{PDM ID (4B, hexa)}}" value="" style="width:40px; margin-left: 4px" />
        </div>
    </div>
</div>

<!-- Other commands available with Abeille's specific FW and dev mode -->
<?php if (isset($dbgDeveloperMode)) { ?>
    <div class="form-group">
        <label class="col-sm-3 control-label">DEV MODE: {{Restoration PDM (Not working)}}</label>
        <div class="col-sm-5">
            <a class="btn btn-danger" style="width:80px" onclick="sendZigate('zgRestorePdm', '')" title="{{Restore le contenu PDM de la Zigate}}">{{Restorer}}</a>
        </div>
    </div>

    <div class="form-group">
        <label class="col-sm-3 control-label">DEV MODE: 0009/zgGetNetworkStatus</label>
        <div class="col-sm-5">
            <a class="btn btn-danger" style="width:80px" onclick="sendZigate('zg0009', '')" title="{{Zigate get network state}}">{{Apply}}</a>
        </div>
    </div>    <div class="form-group">
        <label class="col-sm-3 control-label">DEV MODE: 0021/zgSetChannelMask</label>
        <div class="col-sm-5">
            <a class="btn btn-danger" style="width:80px" onclick="sendZigate('zg0021', '')" title="{{Zigate channel change}}">{{Apply}}</a>
            <input id="idSetChanMask" title="{{Channel mask (8B, hexa)}}" value="" style="width:60px; margin-left: 4px" />
        </div>
    </div>
    <div class="form-group">
        <label class="col-sm-3 control-label">DEV MODE: 0024/zgStartNetwork</label>
        <div class="col-sm-5">
            <a class="btn btn-danger" style="width:80px" onclick="sendZigate('zg0024', '')" title="{{Zigate start network}}">{{Apply}}</a>
        </div>
    </div>
<?php } ?>

<hr>